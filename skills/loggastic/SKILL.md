---
name: loggastic
description: Set up and use Loggastic (locastic/loggastic), the activity log and audit trail bundle for Symfony. Covers how to make a Doctrine entity loggable, select and prepare the log storage, and read or show the activity logs of an object. Use when the user asks to log, audit or track the changes of an entity, or to show who changed what and when, in a Symfony project that uses or will use locastic/loggastic.
---

# Loggastic

Loggastic saves an activity log for each create, update and delete of a loggable Doctrine entity. Each log holds the action, the time, the user, and the changed fields with their values before and after the change.

Do the tasks in this order. Skip a task that is already done.

## 1. Check the installation

1. Make sure that `composer.json` requires `locastic/loggastic`. If it does not, run `composer require locastic/loggastic`.
2. Make sure that `config/bundles.php` contains `Locastic\Loggastic\LocasticLoggasticBundle::class => ['all' => true]`. Add the line if it is missing. An install with `--no-interaction` skips the Flex recipe, so the bundle is not registered.
3. Set the storage with the `locastic_loggastic.storage` option in `config/packages/loggastic.yaml`.

```yaml
locastic_loggastic:
    storage: doctrine

when@test:
    locastic_loggastic:
        storage: in_memory
```

| Value | When to use it |
|---|---|
| `doctrine` | The app has a relational database. The logs go to two shared tables in the default DBAL connection. |
| `elasticsearch` | The default when the option is missing. Needs Elasticsearch 8 or 9 and a PSR-18 HTTP client, for example `composer require symfony/http-client nyholm/psr7`. |
| `in_memory` | Test suites. The logs stay in the PHP process. |

Ask the user before you change the storage of an existing setup. The logs in the old storage do not move to the new storage.

## 2. Make an entity loggable

1. Add the `Loggable` attribute with a serialization group name to the entity class.
2. Add the same group with the `Groups` attribute to each field that the log must track.
3. Import `Groups` from `Symfony\Component\Serializer\Attribute`. Do not import it from `Symfony\Component\Serializer\Annotation`. On Symfony 8, the `Annotation` import does nothing, and the log then tracks no field.
4. Import `Loggable` from `Locastic\Loggastic\Annotation\Loggable`. This namespace is correct, also for the PHP attribute.

```php
<?php

namespace App\Entity;

use Locastic\Loggastic\Annotation\Loggable;
use Symfony\Component\Serializer\Attribute\Groups;

#[Loggable(groups: ['product_log'])]
class Product
{
    private int $id;

    #[Groups(groups: ['product_log'])]
    private string $name;

    #[Groups(groups: ['product_log'])]
    private int $price;

    // ...
}
```

Rules:

- Use a group that only the log uses, for example `product_log`. Do not use an API or form group. A change to that group then also changes the logged fields.
- Do not put the group on passwords, tokens or other secrets. The log saves the field values as they are.
- The bundle reads the attributes of the classes in `src/Entity`. For an entity in a different folder, add the folder to the `locastic_loggastic.loggable_paths` option.
- To track a relation, put the group on the relation field of the parent and on the fields of the related entity that the log needs.
- When only a related entity changes, Doctrine reports only that entity, and the parent gets no log. To log the change on the parent, implement `Locastic\Loggastic\Loggable\LoggableChildInterface` on the related entity. Its `logTo()` method returns the parent. `logTo()` must also return the parent when the related entity is deleted. See [Handling relations](https://github.com/Locastic/Loggastic/blob/master/README.md#handling-relations).

### Save the user

Each log saves the logged-in user. The log saves only the fields of the user class that have the `activity_log` serialization group. Without this group, the `user` value of each log is an empty array. When no user is logged in, for example in a console command, `user` is `null`.

Put the group only on the fields that identify the user, for example the username or the ID:

```php
#[Groups(groups: ['activity_log'])]
private string $username;
```

## 3. Prepare the storage

Run this command after each new loggable class:

```bash
bin/console locastic:activity-logs:create-loggable-indexes
```

- The command creates the two database tables, or two Elasticsearch indexes for each loggable class.
- The command skips the tables and indexes that exist. You can run it again, also on each deployment.
- Do not create the tables by hand.

If the database already has objects of the loggable class, also fill the current data trackers. Loggastic compares each change with these records:

```bash
printf 'ALL\n\n' | bin/console locastic:activity-logs:populate-current-data-trackers
```

The command asks two questions: which loggable class (or `ALL`), and a limit. The piped answers select all classes and no limit. With `--no-interaction`, the command processes only the first class. The output shows one "Dispatched" line for each class. The command clears the trackers of each class that it processes.

With the Doctrine storage, Doctrine also knows the two tables. `make:migration` and `doctrine:migrations:diff` add them to a migration when the database has none, and keep them after that. So a migration or the command can create the tables.

A migration that Loggastic 2.2.1 or earlier generated can contain `DROP TABLE loggastic_activity_log` and `DROP TABLE loggastic_current_data_tracker`. Remove these lines before anyone runs the migration, and tell the user. These lines delete all activity logs.

## 4. Read and show activity logs

Inject `Locastic\Loggastic\DataProvider\ActivityLogProviderInterface`. Do not query the tables or the indexes directly.

```php
// The logs of one object, newest first.
$logs = $activityLogProvider->getActivityLogsByClassAndId(Product::class, $product->getId(), ['loggedAt' => 'desc'], 20, 0);

// The logs of all objects of a class.
$logs = $activityLogProvider->getActivityLogsByClass(Product::class, ['loggedAt' => 'desc'], 20, 0);
```

- The last two arguments are the limit (default 20) and the offset (default 0).
- Always give a sort. Without a sort, the order is not defined.

For a filter by object, action, user or date, or for the number of logs, inject `Locastic\Loggastic\DataProvider\FilterableActivityLogProviderInterface` and give it a `Locastic\Loggastic\Filter\ActivityLogFilter`. This service also has the two methods above. It needs Loggastic 2.4 or later.

```php
use Locastic\Loggastic\Enum\ActivityLogAction;
use Locastic\Loggastic\Filter\ActivityLogFilter;

// The edits that the user "admin" made on 1 December 2026.
$filter = new ActivityLogFilter(
    action: ActivityLogAction::EDITED,
    user: ['username' => 'admin'],
    loggedFrom: new \DateTimeImmutable('2026-12-01'),
    loggedBefore: new \DateTimeImmutable('2026-12-02'),
);

$logs = $activityLogProvider->getActivityLogsByFilter(Product::class, $filter, ['loggedAt' => 'desc'], 20, 0);
$total = $activityLogProvider->countActivityLogsByFilter(Product::class, $filter);
```

- All arguments of `ActivityLogFilter` are optional: `objectId`, `action`, `user`, `loggedFrom` (this time or later) and `loggedBefore` (earlier than this time). A log must match all given conditions.
- The `user` condition names a field of the saved user data and its value, for example `['username' => 'admin']` or `['id' => 5]`. It can only use fields that have the `activity_log` serialization group. It compares text and whole numbers.
- Each condition compares the complete value. The filter has no condition for the changed fields in `dataChanges`.
- For a condition with no value, for example an empty field of a search form, give `null`. An empty string is a value.
- To add a condition to a filter that you got, for example in a decorator of the provider, use `$filter->with(new UserFieldCondition('tenant', 'acme'))`. The condition classes are in `Locastic\Loggastic\Filter\Condition`: `ObjectIdCondition`, `ActionCondition`, `UserFieldCondition`, `LoggedFromCondition`, `LoggedBeforeCondition`. `with()` returns a new filter and never replaces a condition: a log must match both.
- Write the field names of the `user` condition in the code. Do not give it an array from the HTTP request.
- The filter reads one class for each call.
- Sort by `loggedAt`. The sort also accepts `action` and `objectId`, but not with the default index mapping of the `elasticsearch` storage. Other names are ignored.
- `countActivityLogsByFilter()` returns the number of all matching logs. Use it for pagination.
- With the `elasticsearch` storage, the conditions `objectId`, `action` and `user` throw `Locastic\Loggastic\Exception\FilterNotSupportedException` on a server that does not permit runtime fields with a script, for example with `search.allow_expensive_queries: false`. A read gives only the first 10,000 logs of a result: Elasticsearch returns an error if the offset plus the limit is more than 10,000.
- The reads by filter go through each decorator of `ActivityLogProviderInterface`. A decorator must implement `FilterableActivityLogProviderInterface`, or the reads by filter throw `FilterNotSupportedException`.

Each item is a `Locastic\Loggastic\Model\Output\ActivityLog`:

| Getter | Value |
|---|---|
| `getAction()` | `Created`, `Edited`, `Deleted`, or a custom action name |
| `getLoggedAt()` | `\DateTime` of the change, in UTC |
| `getObjectId()` | The ID of the changed object, as a string |
| `getObjectClass()` | The class of the changed object |
| `getUser()` | The user fields with the `activity_log` group, an empty array, or `null` |
| `getRequestUrl()` | The URL of the request that made the change, or `null` |
| `getDataChanges()` | The changed fields of an `Edited` log, or `null` |
| `getContext()` | Request data such as the IP address, or `null` when the context options are off |

For an `Edited` log, `getDataChanges()` returns only the changed fields, split into the values before and after the change:

```json
{
    "previousValues": {"price": 1000},
    "currentValues": {"price": 1200}
}
```

The structure is not a list of old and new pairs for each field. For `Created` and `Deleted` logs, the value is `null`.

Twig example:

```twig
{% for log in activityLogs %}
    {{ log.action }} at {{ log.loggedAt|date('d.m.Y H:i') }} by {{ log.user.username ?? 'system' }}
{% endfor %}
```

Activity logs contain user data and old field values. Protect each page and endpoint that shows them with an access rule. For an API Platform endpoint, see [Expose activity logs as an API Platform endpoint](https://github.com/Locastic/Loggastic/blob/master/README.md#expose-activity-logs-as-an-api-platform-endpoint-any-storage).

## 5. Check the result

1. Create and then change one object of the loggable class, for example in a functional test with the `in_memory` storage.
2. If the Loggastic messages go to an async Messenger transport, run the consumer.
3. Read the logs of the object with the provider. Expect one `Created` log and one `Edited` log with only the changed fields.

If a log is missing, check these causes:

- The `Groups` import comes from `Annotation`, not from `Attribute`.
- The changed field has no group, or a different group than the `Loggable` attribute.
- The entity is not in `src/Entity` and not in `loggable_paths`.
- The storage is not prepared. Run `create-loggable-indexes`.
- The messages go to an async transport, and no consumer runs.
- The change made no difference to a tracked field. Loggastic then saves no `Edited` log.
- The change used a DQL or SQL bulk update. These updates skip the Doctrine events, so Loggastic saves no log.

## Optional features

Each feature is off by default. Turn one on only when the user asks for it.

- Request context: save the IP address, the user agent or the impersonator with each log, or add custom data. See [Saving request context](https://github.com/Locastic/Loggastic/blob/master/README.md#saving-request-context-ip-address-user-agent-impersonator-custom-data).
- MCP: with `locastic_loggastic.context.mcp: true`, each log of an MCP tool call saves the tool and the AI agent. See the same section.
- Async: route the Loggastic messages to an async transport. Use only one consumer for each loggable object. See [Saving logs async](https://github.com/Locastic/Loggastic/blob/master/README.md#saving-logs-async).
- Logs from code: use `Locastic\Loggastic\Logger\ActivityLoggerInterface`, for example to log an action with no data change. See [Custom event listeners](https://github.com/Locastic/Loggastic/blob/master/README.md#custom-event-listeners-for-saving-activity-logs).
- Custom storage: implement the three storage interfaces. See [Custom storage backends](https://github.com/Locastic/Loggastic/blob/master/README.md#custom-storage-backends).
