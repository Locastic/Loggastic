## Loggastic

Loggastic (`locastic/loggastic`) saves an activity log for each create, update and delete of a loggable Doctrine entity. For a setup task or a task that reads activity logs, load the `mate-loggastic` skill.

- Mark the entity with `#[Loggable(groups: ['product_log'])]`, and put the same group on each field that the log must track.
- Import `Groups` from `Symfony\Component\Serializer\Attribute`. Do not import it from `Symfony\Component\Serializer\Annotation`: on Symfony 8, that import silently stops the logging of the field.
- Select the storage with `locastic_loggastic.storage`: `doctrine`, `elasticsearch` (the default) or `in_memory` (for tests).
- After you add a loggable class, run `bin/console locastic:activity-logs:create-loggable-indexes`. If objects of the class already exist, also run `bin/console locastic:activity-logs:populate-current-data-trackers`.
- Read the logs through `ActivityLogProviderInterface`. Do not query the tables or the indexes directly.
- For a filter by object, action, user or date, or for the number of logs, use `FilterableActivityLogProviderInterface` with an `ActivityLogFilter`.
- `dataChanges` holds `previousValues` and `currentValues` with only the changed fields. It is not a list of old and new pairs.
- The log saves only the fields of the user class that have the `activity_log` serialization group.
