<?php

declare(strict_types=1);

use RefactorCircus\Stretch\Domains\Query\Builders\ElasticsearchQueryBuilder;
use RefactorCircus\Stretch\Domains\Query\Builders\RetrieverBuilder;
use RefactorCircus\Stretch\Domains\Query\Enums\Normalizer;
use RefactorCircus\Stretch\Domains\Query\Exceptions\InvalidRetrieverException;
use RefactorCircus\Stretch\Exceptions\StretchException;

function lexicalClause(): array
{
    return ['standard' => ['query' => ['match' => ['passage' => ['query' => 'locks']]]]];
}

function semanticClause(): array
{
    return ['standard' => ['query' => ['semantic' => ['field' => 'passage_semantic', 'query' => 'locks']]]];
}

// ── weighted() ──────────────────────────────────────────

it('wraps a retriever with its weight', function () {
    $r = new RetrieverBuilder;

    expect($r->weighted(lexicalClause(), 2.0))->toBe(['retriever' => lexicalClause(), 'weight' => 2.0]);
});

it('adds the normalizer to a weighted entry when given', function () {
    $r = new RetrieverBuilder;

    expect($r->weighted(lexicalClause(), 0.5, Normalizer::MinMax))
        ->toBe(['retriever' => lexicalClause(), 'weight' => 0.5, 'normalizer' => 'minmax']);
});

it('rejects a negative weight', function () {
    (new RetrieverBuilder)->weighted(lexicalClause(), -0.1);
})->throws(InvalidRetrieverException::class, '[-0.1]');

it('backs each normalizer with its Elasticsearch token', function () {
    expect(Normalizer::None->value)->toBe('none')
        ->and(Normalizer::MinMax->value)->toBe('minmax')
        ->and(Normalizer::L2Norm->value)->toBe('l2_norm')
        ->and(Normalizer::from('l2_norm'))->toBe(Normalizer::L2Norm);
});

// ── rrf() ───────────────────────────────────────────────

it('builds a weighted rrf with bare and weighted entries side by side', function () {
    $builder = new ElasticsearchQueryBuilder;

    $builder->retriever(function (RetrieverBuilder $r) {
        $r->rrf([
            $r->weighted(lexicalClause(), 2.0),
            semanticClause(),
        ], rankWindowSize: 50, rankConstant: 20);
    });

    expect($builder->build()['retriever'])->toBe(['rrf' => [
        'retrievers' => [
            ['retriever' => lexicalClause(), 'weight' => 2.0],
            semanticClause(),
        ],
        'rank_window_size' => 50,
        'rank_constant' => 20,
    ]]);
});

it('sends an array filter on rrf as given', function () {
    $filter = [['term' => ['collection' => 'manuals']], ['term' => ['locale' => 'en']]];

    $rrf = (new RetrieverBuilder)->rrf([lexicalClause(), semanticClause()], filter: $filter);

    expect($rrf['rrf']['filter'])->toBe($filter);
});

it('builds an rrf filter from a callback on a fresh query builder', function () {
    $rrf = (new RetrieverBuilder)->rrf(
        [lexicalClause(), semanticClause()],
        filter: fn (ElasticsearchQueryBuilder $q) => $q->term('collection', 'manuals'),
    );

    expect($rrf['rrf']['filter'])->toBe(['term' => ['collection' => 'manuals']]);
});

it('sends no rrf filter when the callback adds no query', function () {
    $rrf = (new RetrieverBuilder)->rrf([lexicalClause(), semanticClause()], filter: function () {});

    expect($rrf['rrf'])->not->toHaveKey('filter');
});

it('rejects a normalizer on an rrf entry', function () {
    $r = new RetrieverBuilder;

    $r->rrf([$r->weighted(lexicalClause(), 1.0, Normalizer::MinMax), semanticClause()]);
})->throws(InvalidRetrieverException::class, '[rrf] retriever takes no [normalizer]');

it('rejects an rrf with no sub-retrievers', function () {
    (new RetrieverBuilder)->rrf([]);
})->throws(InvalidRetrieverException::class, '[rrf]');

// ── linear() ────────────────────────────────────────────

it('builds a linear retriever with weighted entries, a normalizer and a window', function () {
    $r = new RetrieverBuilder;

    $linear = $r->linear([
        $r->weighted(lexicalClause(), 0.3, Normalizer::MinMax),
        $r->weighted(semanticClause(), 0.7, Normalizer::MinMax),
    ], normalizer: Normalizer::L2Norm, rankWindowSize: 100);

    expect($linear)->toBe(['linear' => [
        'retrievers' => [
            ['retriever' => lexicalClause(), 'weight' => 0.3, 'normalizer' => 'minmax'],
            ['retriever' => semanticClause(), 'weight' => 0.7, 'normalizer' => 'minmax'],
        ],
        'normalizer' => 'l2_norm',
        'rank_window_size' => 100,
    ]])->and($r->build())->toBe($linear);
});

it('wraps a bare linear entry with weight 1.0', function () {
    $linear = (new RetrieverBuilder)->linear([lexicalClause()]);

    expect($linear['linear']['retrievers'])->toBe([['retriever' => lexicalClause(), 'weight' => 1.0]])
        ->and($linear['linear'])->not->toHaveKeys(['normalizer', 'rank_window_size', 'filter']);
});

it('takes a filter and extra options on linear', function () {
    $linear = (new RetrieverBuilder)->linear(
        [lexicalClause()],
        options: ['min_score' => 0.2],
        filter: fn (ElasticsearchQueryBuilder $q) => $q->term('collection', 'manuals'),
    );

    expect($linear['linear']['filter'])->toBe(['term' => ['collection' => 'manuals']])
        ->and($linear['linear']['min_score'])->toBe(0.2);
});

it('rejects a linear retriever with no sub-retrievers', function () {
    (new RetrieverBuilder)->linear([]);
})->throws(InvalidRetrieverException::class, '[linear]');

// ── textSimilarityReranker() ────────────────────────────

it('reranks an rrf retriever with only the required keys by default', function () {
    $builder = new ElasticsearchQueryBuilder;

    $builder->retriever(function (RetrieverBuilder $r) {
        $r->textSimilarityReranker(
            $r->rrf([lexicalClause(), semanticClause()]),
            field: 'passage',
            inferenceText: 'locks',
        );
    });

    expect($builder->build()['retriever'])->toBe(['text_similarity_reranker' => [
        'retriever' => ['rrf' => ['retrievers' => [lexicalClause(), semanticClause()]]],
        'field' => 'passage',
        'inference_text' => 'locks',
    ]]);
});

it('sends the reranker endpoint, window, min score, filter and options when set', function () {
    $r = new RetrieverBuilder;

    $reranker = $r->textSimilarityReranker(
        $r->linear([lexicalClause()]),
        field: 'passage',
        inferenceText: 'locks',
        inferenceId: 'my-rerank',
        rankWindowSize: 40,
        minScore: 0.5,
        options: ['allow_rerank_failures' => true],
        filter: ['term' => ['locale' => 'en']],
    );

    expect($reranker['text_similarity_reranker'])->toMatchArray([
        'field' => 'passage',
        'inference_text' => 'locks',
        'inference_id' => 'my-rerank',
        'rank_window_size' => 40,
        'min_score' => 0.5,
        'filter' => ['term' => ['locale' => 'en']],
        'allow_rerank_failures' => true,
    ])->and($reranker['text_similarity_reranker']['retriever'])->toHaveKey('linear');
});

// ── build() ─────────────────────────────────────────────

it('throws a StretchException when no retriever was set', function () {
    expect(fn () => (new RetrieverBuilder)->build())
        ->toThrow(InvalidRetrieverException::class)
        ->and(InvalidRetrieverException::missing())->toBeInstanceOf(StretchException::class);
});
