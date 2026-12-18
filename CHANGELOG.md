# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- Filters for reading activity logs: `Locastic\Loggastic\DataProvider\FilterableActivityLogProviderInterface` with `getActivityLogsByFilter()` and `countActivityLogsByFilter()`. The new `Locastic\Loggastic\Filter\ActivityLogFilter` holds the conditions: object ID, action, fields of the saved user data, and a date range (`loggedFrom`, `loggedBefore`). Each condition is an object of a class in `Locastic\Loggastic\Filter\Condition`: `ObjectIdCondition`, `ActionCondition`, `UserFieldCondition`, `LoggedFromCondition` and `LoggedBeforeCondition`. They implement the new `ActivityLogConditionInterface`. `ActivityLogFilter::with()` returns a filter with more conditions, and it never replaces a condition. The filters work with the `doctrine`, `elasticsearch` and `in_memory` storages, also for logs that are already saved. The service of `ActivityLogProviderInterface` implements the new interface, and `ActivityLogProviderInterface` does not change
- `countActivityLogsByFilter()` returns the number of all activity logs of a class that match a filter, for example for pagination
- On Elasticsearch, the conditions for the object ID, the action and the user use the same exact check as the reads by object ID (see "Fixed"). On a server that does not permit the check, for example with `search.allow_expensive_queries: false`, a filter with one of these conditions throws `FilterNotSupportedException`. It never returns more logs than the filter asks for. A filter with only a date range works on such a server
- The sort of `getActivityLogsByFilter()` accepts the fields `loggedAt`, `action` and `objectId`, and ignores other names. The Elasticsearch storage does not send the sort of the caller to the server with no check, as the older reads do. On Elasticsearch, a sort by `action` or `objectId` needs an index that maps the field as `keyword`. With the default mapping, sort by `loggedAt`
- `Locastic\Loggastic\Storage\FilterableActivityLogStorageInterface` (`findByFilter()`, `countByFilter()`), implemented by the three built-in storages. It extends `ActivityLogStorageInterface`, which does not change. A custom storage that does not implement it keeps working, and the filter methods of the provider then throw the new `Locastic\Loggastic\Exception\FilterNotSupportedException`. A storage reads the conditions with `ActivityLogFilter::getConditions()`. It applies each one, or it throws `FilterNotSupportedException`, also for a condition class that it does not know. A later condition of the bundle is thus a new class, and no new storage interface
- The reads by filter go through each decorator of the `ActivityLogProviderInterface` service, for example one that limits the logs to one tenant. A decorator gets them if it implements `FilterableActivityLogProviderInterface`. A decorator that implements only `ActivityLogProviderInterface` keeps working for the older reads, and the reads by filter then throw `FilterNotSupportedException`
- `Locastic\Loggastic\Exception\InvalidActivityLogFilterException` for a `user` condition with an invalid field name or value, and for a negative limit or offset of a read by filter, in the provider and in the three built-in storages
- `Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchCountServiceInterface` with `countCollection()`, implemented by `ElasticsearchService`
- README: section "Filter and count activity logs"
- CI: the workflow "Doctrine platforms" runs the filter tests of the Doctrine storage on MySQL, MariaDB and PostgreSQL. The functional tests run against a server with `search.allow_expensive_queries: false`, so they fail if a version of Elasticsearch changes the error text for that setting
- Skill and instructions for coding agents, `context7.json`: the filter methods

### Changed
- README: the limits of the API Platform state provider example name the new filter and count methods

### Fixed
- Doctrine storage on MySQL and MariaDB: a read with the sort `['loggedAt' => 'desc']` sorted all activity logs of the class for each page. The rule for logs with the same timestamp had the opposite direction of the sort, so the database could not read the rows in the order of the index. In a test with 1,000,000 logs of one class on MySQL 8.4, a newest-first page of 20 logs took 4 seconds or more before the fix, and less than 10 ms after it
- Upgrade note for the fix above: logs that have the same values in the sort fields now come in the direction of the first sort field. A newest-first list shows the log that was saved later first. Before the fix, it showed the earlier log first. This changes only the order of logs from the same second, in the `doctrine` and `in_memory` storages
- `in_memory` storage: a sort by `objectId` or `action` compared two values that look like numbers as numbers, so the object ID `9` came before `10`. It now compares text, as the `doctrine` storage does
- Elasticsearch storage: reads by object ID compared words and not the complete ID, because the default index mapping saves `objectId` as analyzed text. `ActivityLogProviderInterface::getActivityLogsByClassAndId()` for the ID `15` also returned the logs of the ID `15-b`, and it returned nothing for an ID such as `15-b` or a UUID. The read of the current data tracker had the same defect, so the bundle did not log an update of an object that has such an ID, or an ID that is one word of a different ID. The reads now find only the complete object ID, with the letter case as saved. They work on existing indexes, and a reindex is not necessary. The `doctrine` and `in_memory` storages did not have this defect
- Upgrade note for the fix above: the updates that were not logged did not update the current data tracker. Thus, after the upgrade, the first `Edited` log of such an object shows all changes since its last saved tracker. To start from the current data instead, run `bin/console locastic:activity-logs:populate-current-data-trackers` for the class after the upgrade
- Upgrade note for the fix above: the exact reads use an Elasticsearch runtime field with a Painless script, on top of a phrase query on the indexed field. Elasticsearch permits both by default. A server that does not permit them (`search.allow_expensive_queries: false`, or `script.allowed_types` or `script.allowed_contexts` without inline scripts for runtime fields) gets the phrase query alone, so the reads do not fail there. On such a server the reads find an ID such as `15-b` or a UUID, but the ID `15` still also finds `15-b`, and the letter case is not compared

## [2.3.0] - 2026-12-03

### Added
- `context.mcp` configuration option, `false` by default: when an MCP tool call makes the change, each activity log saves the tool name (`mcpTool`) and the name and version of the MCP client, the AI agent app (`mcpClientName`, `mcpClientVersion`). It works for API Platform MCP tools and `symfony/mcp-bundle` tools, over HTTP and stdio, and with all MCP protocol versions that `mcp/sdk` supports (2024-11-05 to 2026-07-28). Each value is left out when it is not available, and all values are left out when the change does not come from an MCP tool call. The option needs `symfony/mcp-bundle` (`mcp/sdk` 0.9 or later), which stays an optional dependency
- `Locastic\Loggastic\Context\McpContextProvider`, the context provider of the `context.mcp` option
- README: section about saving which AI agent made a change
- `DoctrineStorageInitializer::configureSchema()`: adds the two tables to a schema of the storage connection
- Skill for coding agents in `skills/loggastic/SKILL.md` (Agent Skills format): make an entity loggable, prepare the storage, read and show activity logs
- `INSTRUCTIONS.md`: short rules for coding agents
- `composer.json`: `extra.ai-mate` section, so Symfony AI Mate (`vendor/bin/mate discover`) installs the skill as `mate-loggastic` and adds the rules to `mate/AGENT_INSTRUCTIONS.md`. No new dependency
- README: section "Using Loggastic with coding agents", with and without Symfony AI Mate
- `context7.json`: rule about the `activity_log` serialization group of the logged-in user

### Fixed
- Doctrine storage: `doctrine:schema:update`, `doctrine:migrations:diff` and `make:migration` generated `DROP TABLE` for the `loggastic_activity_log` and `loggastic_current_data_tracker` tables, so running the migration deleted all activity logs. The new `Locastic\Loggastic\Bridge\Doctrine\Storage\DoctrineStorageSchemaListener` adds the two tables to the schema that the ORM generates, as Symfony Messenger does for its table. The schema tools now keep the tables and create them when they are missing. A table that the `schema_filter` of the connection hides stays out. If you generated a migration with an earlier version, remove its `DROP TABLE` lines for these tables before you run it
- README: the Twig example for activity logs used `log.objectType`, which does not exist, and failed in debug mode. It now shows the short class name from `objectClass`. It also shows `system` for a log without a logged-in user, where `log.user.username` failed in debug mode

## [2.2.1] - 2026-12-02

### Added
- README: example that exposes activity logs as an API Platform endpoint with a state provider on top of `ActivityLogProviderInterface`; it works with the `doctrine` storage and with the `elasticsearch` storage
- README: the API Platform examples are tested with API Platform 4.1, 4.2, 4.3, 4.4 and 5.0 (#31)
- README: note about stateless API Platform routes and a firewall that uses the session
- README: section "Saving the logged-in user": the `activity_log` serialization group selects the fields of the logged-in user that are saved with each activity log; without the group, the `user` field is an empty array

### Changed
- README: the installation section explains the Symfony Flex recipe (it registers the bundle and creates `config/packages/loggastic.yaml`) and shows how to register the bundle when the recipe did not run

### Fixed
- The Doctrine listener no longer writes an `objectId` property on each deleted entity to keep its identifier until the delete is logged. PHP 8.2 and later reported "Creation of dynamic property ... is deprecated" for every deleted entity, also for entities that are not loggable. An entity with its own `objectId` property had its value overwritten, or the delete failed when the property was not public
- In debug mode, a new or changed `#[Loggable]` class was ignored until `cache:clear`. The list of loggable classes was kept in the `cache.system` pool, which survives the container rebuild after a change in the loggable paths. In debug mode the list is now kept in memory for the current process only. Without debug mode nothing changes
- README: the API Platform example for the Elasticsearch storage declared an endpoint for one activity log on the `*_activity_log` index pattern, which always returned 404; the example now has the collection endpoint only, and a second example shows both endpoints on an exact index name
- README: the `ActivityLogProviderInterface` method signatures now show the `$limit` and `$offset` parameters

## [2.2.0] - 2026-12-01

### Added
- Activity log context: each activity log can hold additional data about how the change was made, available through the new `Locastic\Loggastic\Model\ContextAwareLogInterface::getContext()` on `ActivityLog` and `ActivityLogInput`
- `context` configuration option with three opt-in values, all `false` by default: `ip_address` (client IP address), `user_agent` (User-Agent header) and `impersonator` (identifier of the original user during impersonation)
- `Locastic\Loggastic\Context\ActivityLogContextProviderInterface` to save custom data with each activity log; implementations are autoconfigured with the `locastic_loggastic.context_provider` tag
- `Locastic\Loggastic\Message\ContextAwareActivityLogMessageInterface`, implemented by the create, update and delete messages, so context can also be set from a `PreDispatchActivityLogMessageEvent` listener
- Doctrine storage: nullable `context_data` JSON column on the activity log table; `locastic:activity-logs:create-loggable-indexes` adds the column to tables created by earlier versions and keeps the existing logs. Tables without the column keep working while no context is saved; saving context to such a table throws the new `OutdatedStorageSchemaException` with the command to run
- `Locastic\Loggastic\Exception\LoggasticException` as the base class for exceptions thrown by the bundle
- README: "How Loggastic compares" section with a comparison table against auditor-bundle (storage, logged fields, write path, related objects, test suites, log viewer, log cleanup)

### Changed
- README: the Doctrine storage section no longer says that no Elasticsearch dependency is needed; the Elasticsearch PHP client is still a Composer dependency, only the server and the configuration are not needed
- README: the quick start and the storage section start with the Doctrine storage, which needs no extra infrastructure (Elasticsearch stays the default); the introduction names the bundle an activity log and audit trail bundle; a GitHub Actions badge shows the test status
- `audit` added to the Packagist keywords; the package description now names the audit trail

### Removed
- Obsolete Travis CI configuration (`.travis.yml`); CI runs on GitHub Actions
- README note that announced YAML and XML examples as "coming soon"; the examples are already in the README

## [2.1.0] - 2026-07-07

### Added
- `storage` configuration option to select the storage backend: `elasticsearch` (default), `doctrine` or `in_memory`; when a non-Elasticsearch backend is selected, no Elasticsearch services are registered
- Doctrine DBAL storage adapter in `Locastic\Loggastic\Bridge\Doctrine\Storage`: stores activity logs and current data trackers in two shared database tables with JSON columns, works with any DBAL-supported database (PostgreSQL, MySQL, SQLite, ...) and requires no Elasticsearch; each object keeps a single current data tracker row, so repeated saves (message retries, re-running the populate command) update it instead of failing
- In-memory storage adapter in `Locastic\Loggastic\Storage\InMemory` for running the full logging flow in test suites without an external service
- `doctrine/dbal` (`^3.8 || ^4.0`) added as an explicit dependency

## [2.0.0] - 2026-07-03

Major release: pluggable storage. Elasticsearch is now one storage backend
behind three storage-agnostic interfaces, on a modernized foundation
(Elasticsearch 8/9 client, Symfony 6.4-8.x, DoctrineBundle 2/3, modern bundle
layout). See UPGRADE-2.0.md for the migration guide.

### Added
- Storage abstraction: `ActivityLogStorageInterface`, `CurrentDataTrackerStorageInterface` and `StorageInitializerInterface` in the new `Locastic\Loggastic\Storage` namespace; implement and alias them to store activity logs in a custom backend
- Elasticsearch implementations of the storage interfaces in `Locastic\Loggastic\Bridge\Elasticsearch\Storage` (used by default, no configuration changes needed)
- Support for Symfony 8 and DoctrineBundle 3 (`symfony/*` now `^6.4 || ^7.0 || ^8.0`, `doctrine/doctrine-bundle` now `^2.8 || ^3.0`), with Symfony 8 CI legs
- Basic auth (`elastic_user`, `elastic_password`) and `elastic_ssl_verification` config options for secured Elasticsearch clusters (originally proposed in #26 by @jakubdusek)
- Tests matrix now also runs against Elasticsearch 9

### Changed
- **Breaking:** serializer attributes moved from the `Symfony\Component\Serializer\Annotation` namespace (removed in Symfony 8) to `Symfony\Component\Serializer\Attribute`; update the `Groups` import on your loggable entities
- **Breaking:** `ActivityLogDoctrineSubscriber` no longer implements DoctrineBundle's `EventSubscriberInterface` (removed in DoctrineBundle 3) and is registered as per-event `doctrine.event_listener` instead
- **Breaking:** migrated to the modern bundle directory layout: service configuration moved from `src/Resources/config/` to `config/`, and the bundle now extends `AbstractBundle`; the `LocasticLoggasticExtension` and `Configuration` classes were removed (see UPGRADE-2.0.md)
- **Breaking:** upgraded to `elasticsearch/elasticsearch` `^8.0 || ^9.0`; Elasticsearch 7 servers are no longer supported and a PSR-18 HTTP client implementation is required (see UPGRADE-2.0.md)
- **Breaking:** `ElasticsearchClientInterface::getClient()` now returns `Elastic\Elasticsearch\Client` instead of `Elasticsearch\Client`
- **Breaking:** core services (`ActivityLogProcessor`, `ActivityLogProvider`, `CurrentDataTrackerProvider`, `PopulateCurrentDataTrackersHandler` and the console commands) now depend on the storage interfaces instead of `ElasticsearchServiceInterface`/`ElasticsearchContextFactoryInterface`/`ElasticsearchIndexFactoryInterface`; their constructor signatures changed (see UPGRADE-2.0.md)
- **Breaking:** `ActivityLogProviderInterface::getActivityLogsByIndexAndId()` was removed; use `ElasticsearchActivityLogStorage::findByIndexAndObjectId()` for index-based reads
- **Breaking:** `ElasticNormalizationContextTrait` moved to `Locastic\Loggastic\Serializer\Traits\NormalizationContextTrait` (it is not Elasticsearch-specific)
- `locastic:activity-logs:create-loggable-indexes` output is storage-neutral ("Creating ... activity log storage" instead of "... activity_log index"); the command name is unchanged

### Removed
- **Breaking:** `ActivityLogProvider::getCurrentDataTrackerByClassAndId()`, which declared an `?array` return type but returned an object and threw a `TypeError` on every hit; use `CurrentDataTrackerProviderInterface` instead
- **Breaking:** the unused `IndexNotFoundException` class

### Fixed
- `ElasticsearchService::getItemById()` always returned null because it compared the hit total against an integer while Elasticsearch returns an object
- Deleting an entity together with its `LoggableChildInterface` children crashed the update handler: the child's delete log triggers an update log for the parent, whose identifier Doctrine has already cleared; such updates are now skipped
- `ElasticsearchService::bulkCreate()` now refreshes the index like `createItem()` and `updateItem()` already do; previously, current data trackers written by the populate command were not immediately searchable, so updates arriving right after population were silently dropped

## [1.2.0] - 2026-07-02

First stable release. The project now follows semantic versioning: breaking
changes only in major versions, deprecations announced at least one minor
release ahead.

### Added
- Support for Symfony 6.4 (LTS): all `symfony/*` requirements now accept `^6.4 || ^7.0` (#35)
- `ElasticsearchClientInterface` and `ElasticsearchServiceInterface`; services now type-hint the interfaces, enabling decoration (#32, thanks @manuel-gamma)
- PHPStan (level 6) and PHP-CS-Fixer with a dedicated Quality CI workflow (#34)
- Tests matrix CI workflow covering PHP 8.2/8.3/8.4 with Symfony 6.4 and 7.4 (#35)
- `CHANGELOG.md`, `CONTRIBUTING.md`, `SECURITY.md`, `UPGRADE-2.0.md`, and GitHub issue/PR templates (#34, #35)

### Changed
- `doctrine/annotations` (abandoned upstream) is no longer a dependency; configure loggable classes with the `#[Loggable]` PHP attribute or XML/YAML (#35)

### Deprecated
- `AnnotationLoggableContextCollectionFactory`, to be removed in 2.0; use `AttributeLoggableContextCollectionFactory` with the `#[Loggable]` attribute instead (#35)

### Fixed
- `composer install` failing on fresh checkouts: widened `7.3.*` pins blocked by security advisories, removed the `extra.symfony.require` pin, moved test-app-only packages to `require-dev`, and capped `symfony/var-exporter` below 8.0 (#33)
- Test kernel no longer imports the `config/reference.php` auto-generated by Symfony 7.4 in debug mode (#33)
- PHP 8.4 implicit-nullable deprecations in `ActivityLogCollectionNormalizer` (#34)
- Wrong value type annotation on `LoggableContextCollection::getIterator()` (#34)

For releases up to and including v1.1.6-beta, see the
[GitHub releases page](https://github.com/Locastic/Loggastic/releases).
