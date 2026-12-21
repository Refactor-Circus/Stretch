<?php

declare(strict_types=1);

namespace RefactorCircus\Stretch\Domains\Query\Enums;

/**
 * How a `linear` retriever brings a sub-retriever's scores onto a common
 * scale before weighting them. The backing value is the Elasticsearch token,
 * so config maps in with `Normalizer::from()`.
 *
 * @see https://www.elastic.co/docs/reference/elasticsearch/rest-apis/retrievers/linear-retriever
 */
enum Normalizer: string
{
    /** Scores are used as they are. */
    case None = 'none';

    /** score = (score - min) / (max - min). */
    case MinMax = 'minmax';

    /** Scores divided by their L2 norm (Elasticsearch 9.1+). */
    case L2Norm = 'l2_norm';
}
