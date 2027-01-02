<?php

declare(strict_types=1);

namespace RefactorCircus\Stretch\Domains\Connection\Enums;

/**
 * The changes to a cluster that are announced: to its indexes, aliases,
 * templates, pipelines, synonyms and inference endpoints, and to documents
 * picked by a query. Writing single documents, in bulk or not, and searching
 * are not, since they happen all the time.
 */
enum ClusterOperation: string
{
    case DeleteByQuery = 'delete_by_query';
    case UpdateByQuery = 'update_by_query';
    case CreateIndex = 'create_index';
    case DeleteIndex = 'delete_index';
    case PutMapping = 'put_mapping';
    case Reindex = 'reindex';
    case UpdateAliases = 'update_aliases';
    case PutSynonyms = 'put_synonyms';
    case DeleteSynonyms = 'delete_synonyms';
    case PutSynonymRule = 'put_synonym_rule';
    case DeleteSynonymRule = 'delete_synonym_rule';
    case PutIndexTemplate = 'put_index_template';
    case DeleteIndexTemplate = 'delete_index_template';
    case PutPipeline = 'put_pipeline';
    case DeletePipeline = 'delete_pipeline';
    case PutInferenceEndpoint = 'put_inference_endpoint';
    case DeleteInferenceEndpoint = 'delete_inference_endpoint';
}
