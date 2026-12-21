<?php

declare(strict_types=1);

namespace RefactorCircus\Stretch\Domains\Query\Exceptions;

use RefactorCircus\Stretch\Exceptions\StretchException;

/**
 * A retriever was built in a shape Elasticsearch would reject.
 */
final class InvalidRetrieverException extends StretchException
{
    public static function missing(): self
    {
        return new self('No retriever set on RetrieverBuilder. Call standard(), knn(), rrf(), linear() or textSimilarityReranker() first.');
    }

    public static function emptyRetrievers(string $type): self
    {
        return new self("The [{$type}] retriever needs at least one sub-retriever.");
    }

    public static function negativeWeight(float $weight): self
    {
        return new self("A retriever weight must not be negative; got [{$weight}].");
    }

    public static function normalizerOnRrf(): self
    {
        return new self('The [rrf] retriever takes no [normalizer]; use linear() to normalize and weight scores.');
    }
}
