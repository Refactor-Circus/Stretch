# Standards for Retrievers and inference for hybrid search

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| stretch/fluent-builder | docs/agent/standards/stretch/fluent-builder.md | local | New RetrieverBuilder methods |
| stretch/callback-sub-builders | docs/agent/standards/stretch/callback-sub-builders.md | local | `filter` callbacks |
| stretch/empty-clause-skip | docs/agent/standards/stretch/empty-clause-skip.md | local | Empty filter callback sends nothing |
| stretch/raw-escape-hatch | docs/agent/standards/stretch/raw-escape-hatch.md | local | `$options` on every retriever |
| errors/exceptions | vendor/refactor-circus/standards/standards/errors/exceptions.md | refactor-circus/standards@dev-main | InvalidRetrieverException; client 404 mapping and wrapping |
| data/value-objects | vendor/refactor-circus/standards/standards/data/value-objects.md | refactor-circus/standards@dev-main | Normalizer enum |
| architecture/public-api | vendor/refactor-circus/standards/standards/architecture/public-api.md | refactor-circus/standards@dev-main | Stretch methods, facade docblock, final classes |
| architecture/naming | vendor/refactor-circus/standards/standards/architecture/naming.md | refactor-circus/standards@dev-main | Exception and enum names |
| architecture/domain-modules | vendor/refactor-circus/standards/standards/architecture/domain-modules.md | refactor-circus/standards@dev-main | Enums/ and Exceptions/ under Domains/Query |
| testing/test-build-output | docs/agent/standards/testing/test-build-output.md | local | Retriever shape tests |
| testing/mock-client-contract | docs/agent/standards/testing/mock-client-contract.md | local | Stretch delegation tests |
| testing/pest-style | docs/agent/standards/testing/pest-style.md | local | Test style |
| testing/test-layers | docs/agent/standards/testing/test-layers.md | local | Unit vs Feature placement |
| stretch/testbench-harness | docs/agent/standards/stretch/testbench-harness.md | local | Config set inline in beforeEach |
