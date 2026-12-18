<?php

declare(strict_types=1);

namespace RefactorCircus\Stretch\Domains\Query\Builders;

use RefactorCircus\Stretch\Domains\Query\Enums\Normalizer;
use RefactorCircus\Stretch\Domains\Query\Exceptions\InvalidRetrieverException;

/**
 * Fluent builder for Elasticsearch retrievers (hybrid search).
 *
 * Retrievers are the modern Elasticsearch API for composing hybrid search
 * pipelines. A retriever can be:
 *
 *  - `standard`: wraps a regular query DSL clause
 *  - `knn`: approximate k-nearest-neighbour vector search
 *  - `rrf`: Reciprocal Rank Fusion over multiple sub-retrievers, optionally weighted
 *  - `linear`: weighted sum of normalized sub-retriever scores
 *  - `text_similarity_reranker`: reranks another retriever's top documents
 *    with a rerank inference endpoint
 *
 * The terminal retriever on the builder is the one set by whichever builder
 * method is called last. Every method also returns its clause, so compose
 * inline: `$r->textSimilarityReranker($r->rrf([$r->standard(...), $r->knn(...)]), ...)`.
 * The outer call runs last, so it becomes the terminal retriever.
 *
 * Requires Elasticsearch 8.14+ for retrievers; 8.15+ for stable RRF; 9.2+
 * for weighted RRF and a top-level linear normalizer.
 *
 * @see https://www.elastic.co/docs/reference/elasticsearch/rest-apis/retrievers
 */
final class RetrieverBuilder
{
    /**
     * The retriever that will be emitted as the top-level retriever clause.
     */
    private ?array $retriever = null;

    /**
     * Set the top-level retriever to a `standard` retriever.
     *
     * A standard retriever wraps a regular query DSL clause. Call with a
     * callback to build the inner query using a fresh query builder.
     *
     * When used inline (e.g. as a sub-retriever for `rrf()`), this method
     * still mutates the builder's current retriever — pass the return value
     * directly to `rrf()` rather than storing it.
     *
     * @param  callable  $callback  Callback receiving an ElasticsearchQueryBuilder
     * @param  array  $options  Extra options (filter, min_score, etc.)
     * @return array The built standard retriever clause
     */
    public function standard(callable $callback, array $options = []): array
    {
        $queryBuilder = new ElasticsearchQueryBuilder;
        $callback($queryBuilder);

        $query = $queryBuilder->build()['query'] ?? null;

        $standard = array_merge($query !== null ? ['query' => $query] : [], $options);
        $retriever = ['standard' => $standard];

        $this->retriever = $retriever;

        return $retriever;
    }

    /**
     * Set the top-level retriever to a `knn` retriever.
     *
     * @param  string  $field  The dense_vector field to search
     * @param  array  $queryVector  The query vector
     * @param  int  $k  Number of nearest neighbours to return
     * @param  int|null  $numCandidates  Candidates per shard (defaults to max(k*10, 100))
     * @param  array  $options  Extra options (filter, similarity, query_vector_builder, etc.)
     * @return array The built knn retriever clause
     */
    public function knn(string $field, ?array $queryVector, int $k = 10, ?int $numCandidates = null, array $options = []): array
    {
        $knn = [
            'field' => $field,
            'k' => $k,
            'num_candidates' => $numCandidates ?? max($k * 10, 100),
        ];

        if ($queryVector !== null && ! isset($options['query_vector_builder'])) {
            $knn['query_vector'] = $queryVector;
        }

        $knn = array_merge($knn, $options);

        $retriever = ['knn' => $knn];
        $this->retriever = $retriever;

        return $retriever;
    }

    /**
     * Wrap a sub-retriever with its weight (and, for `linear()`, its
     * normalizer): the `{retriever, weight}` entry form `rrf` and `linear`
     * accept. Does not change the terminal retriever.
     *
     * @param  array  $retriever  A retriever clause (from standard(), knn(), rrf(), ...)
     * @param  float  $weight  Non-negative multiplier for this retriever's contribution
     * @param  Normalizer|null  $normalizer  Score normalization (linear() only)
     * @return array{retriever: array, weight: float, normalizer?: string}
     *
     * @throws InvalidRetrieverException When the weight is negative
     */
    public function weighted(array $retriever, float $weight = 1.0, ?Normalizer $normalizer = null): array
    {
        if ($weight < 0) {
            throw InvalidRetrieverException::negativeWeight($weight);
        }

        $entry = ['retriever' => $retriever, 'weight' => $weight];

        if ($normalizer !== null) {
            $entry['normalizer'] = $normalizer->value;
        }

        return $entry;
    }

    /**
     * Set the top-level retriever to an `rrf` (Reciprocal Rank Fusion) retriever.
     *
     * Combines multiple sub-retrievers by rank position rather than score,
     * making it ideal for hybrid search where the score scales of the
     * sub-retrievers (e.g. BM25 and kNN similarity) are not comparable.
     * Entries may be bare clauses or `weighted()` entries (Elasticsearch 9.2+).
     *
     * @param  array  $retrievers  Sub-retriever clauses and/or weighted() entries
     * @param  int|null  $rankWindowSize  Documents pulled from each sub-retriever (Elasticsearch default: 10)
     * @param  int|null  $rankConstant  Constant added to rank in the RRF formula (Elasticsearch default: 60)
     * @param  array  $options  Extra keys merged into the clause (min_score, ...)
     * @param  array|callable|null  $filter  Query (or list of queries) applied to every sub-retriever, or a callback building one
     * @return array The built rrf retriever clause
     *
     * @throws InvalidRetrieverException When the list is empty or an entry carries a normalizer
     *
     * @example
     * ```php
     * $r->rrf([
     *     $r->weighted($r->standard(fn ($q) => $q->match('title', 'Laravel')), 2.0),
     *     $r->knn('title_vector', $vector, k: 10),
     * ], rankWindowSize: 50, filter: fn ($q) => $q->term('status', 'published'));
     * ```
     */
    public function rrf(array $retrievers, ?int $rankWindowSize = null, ?int $rankConstant = null, array $options = [], array|callable|null $filter = null): array
    {
        if ($retrievers === []) {
            throw InvalidRetrieverException::emptyRetrievers('rrf');
        }

        foreach ($retrievers as $entry) {
            if (is_array($entry) && isset($entry['retriever'], $entry['normalizer'])) {
                throw InvalidRetrieverException::normalizerOnRrf();
            }
        }

        $rrf = ['retrievers' => array_values($retrievers)];

        if ($rankWindowSize !== null) {
            $rrf['rank_window_size'] = $rankWindowSize;
        }

        if ($rankConstant !== null) {
            $rrf['rank_constant'] = $rankConstant;
        }

        return $this->terminal('rrf', $this->withFilter($rrf, $filter), $options);
    }

    /**
     * Set the top-level retriever to a `linear` retriever: a weighted sum of
     * the sub-retrievers' (normalized) scores.
     *
     * Every entry is sent in the `{retriever, weight[, normalizer]}` form
     * Elasticsearch requires; a bare clause is wrapped with weight 1.0.
     *
     * @param  array  $retrievers  Sub-retriever clauses and/or weighted() entries
     * @param  Normalizer|null  $normalizer  Default normalizer for entries without one (Elasticsearch 9.2+)
     * @param  int|null  $rankWindowSize  Documents pulled from each sub-retriever (Elasticsearch default: 10)
     * @param  array  $options  Extra keys merged into the clause (min_score, query, fields, ...)
     * @param  array|callable|null  $filter  Query (or list of queries) applied to every sub-retriever, or a callback building one
     * @return array The built linear retriever clause
     *
     * @throws InvalidRetrieverException When the list is empty
     *
     * @example
     * ```php
     * $r->linear([
     *     $r->weighted($r->standard(fn ($q) => $q->match('title', 'Laravel')), 0.3),
     *     $r->weighted($r->knn('title_vector', $vector, k: 10), 0.7),
     * ], normalizer: Normalizer::MinMax);
     * ```
     */
    public function linear(array $retrievers, ?Normalizer $normalizer = null, ?int $rankWindowSize = null, array $options = [], array|callable|null $filter = null): array
    {
        if ($retrievers === []) {
            throw InvalidRetrieverException::emptyRetrievers('linear');
        }

        $linear = ['retrievers' => array_map(
            fn (array $entry): array => isset($entry['retriever']) ? $entry : $this->weighted($entry),
            array_values($retrievers),
        )];

        if ($normalizer !== null) {
            $linear['normalizer'] = $normalizer->value;
        }

        if ($rankWindowSize !== null) {
            $linear['rank_window_size'] = $rankWindowSize;
        }

        return $this->terminal('linear', $this->withFilter($linear, $filter), $options);
    }

    /**
     * Set the top-level retriever to a `text_similarity_reranker`: the child
     * retriever's top documents are reranked by a rerank inference endpoint
     * comparing `$field` with `$inferenceText`.
     *
     * @param  array  $retriever  The child retriever clause (standard, knn, rrf, linear, ...)
     * @param  string  $field  Document field compared against the inference text
     * @param  string  $inferenceText  Text the documents are compared to (usually the user's query)
     * @param  string|null  $inferenceId  Rerank endpoint (Elasticsearch default: .rerank-v1-elasticsearch)
     * @param  int|null  $rankWindowSize  Top documents reranked (Elasticsearch default: 10)
     * @param  float|null  $minScore  Drop documents the reranker scores below this
     * @param  array  $options  Extra keys merged into the clause (allow_rerank_failures, chunk_rescorer, ...)
     * @param  array|callable|null  $filter  Query (or list of queries) applied to the child retriever, or a callback building one
     * @return array The built text_similarity_reranker retriever clause
     */
    public function textSimilarityReranker(
        array $retriever,
        string $field,
        string $inferenceText,
        ?string $inferenceId = null,
        ?int $rankWindowSize = null,
        ?float $minScore = null,
        array $options = [],
        array|callable|null $filter = null,
    ): array {
        $reranker = ['retriever' => $retriever, 'field' => $field, 'inference_text' => $inferenceText];

        if ($inferenceId !== null) {
            $reranker['inference_id'] = $inferenceId;
        }

        if ($rankWindowSize !== null) {
            $reranker['rank_window_size'] = $rankWindowSize;
        }

        if ($minScore !== null) {
            $reranker['min_score'] = $minScore;
        }

        return $this->terminal('text_similarity_reranker', $this->withFilter($reranker, $filter), $options);
    }

    /**
     * Build the final retriever clause.
     *
     * @return array The retriever clause to insert at the top level of the search body
     *
     * @throws InvalidRetrieverException If no retriever has been set
     */
    public function build(): array
    {
        if ($this->retriever === null) {
            throw InvalidRetrieverException::missing();
        }

        return $this->retriever;
    }

    /**
     * Add `filter` to a compound clause: an array is sent as given; a
     * callback builds it on a fresh query builder and adds nothing when it
     * built no query.
     */
    private function withFilter(array $clause, array|callable|null $filter): array
    {
        if (is_callable($filter)) {
            $queryBuilder = new ElasticsearchQueryBuilder;
            $filter($queryBuilder);
            $filter = $queryBuilder->build()['query'] ?? null;
        }

        if ($filter !== null && $filter !== []) {
            $clause['filter'] = $filter;
        }

        return $clause;
    }

    /**
     * Merge the extra options and make the clause the terminal retriever.
     */
    private function terminal(string $type, array $clause, array $options): array
    {
        $retriever = [$type => array_merge($clause, $options)];
        $this->retriever = $retriever;

        return $retriever;
    }
}
