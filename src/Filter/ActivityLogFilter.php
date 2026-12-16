<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Filter;

use Locastic\Loggastic\Exception\InvalidActivityLogFilterException;

/**
 * Conditions for reading the activity logs of one loggable class. A log must
 * match all given conditions. A filter without conditions matches every log.
 *
 * Text conditions compare the complete value: the action "Created" does not
 * match "Created by import". Stored timestamps have a precision of one second.
 */
final class ActivityLogFilter
{
    private const USER_FIELD_PATTERN = '/^[A-Za-z0-9_-]+$/D';

    private readonly ?string $objectId;

    /** @var array<string, string> */
    private readonly array $user;

    private readonly ?\DateTimeImmutable $loggedFrom;

    private readonly ?\DateTimeImmutable $loggedBefore;

    /**
     * @param string|int|null           $objectId     identifier of the logged object
     * @param string|null               $action       action name, for example ActivityLogAction::EDITED or a custom action name
     * @param array<string, string|int> $user         fields of the saved user data and the value that each one must have, for example ['username' => 'admin']
     * @param \DateTimeInterface|null   $loggedFrom   only logs from this time or later
     * @param \DateTimeInterface|null   $loggedBefore only logs earlier than this time
     *
     * @throws InvalidActivityLogFilterException when the user condition has an invalid field name or value
     */
    public function __construct(
        string|int|null $objectId = null,
        private readonly ?string $action = null,
        array $user = [],
        ?\DateTimeInterface $loggedFrom = null,
        ?\DateTimeInterface $loggedBefore = null,
    ) {
        $this->objectId = null === $objectId ? null : (string) $objectId;
        $this->user = self::normalizeUser($user);
        $this->loggedFrom = null === $loggedFrom ? null : \DateTimeImmutable::createFromInterface($loggedFrom);
        $this->loggedBefore = null === $loggedBefore ? null : \DateTimeImmutable::createFromInterface($loggedBefore);
    }

    public function getObjectId(): ?string
    {
        return $this->objectId;
    }

    public function getAction(): ?string
    {
        return $this->action;
    }

    /**
     * @return array<string, string> field name of the saved user data => expected value
     */
    public function getUser(): array
    {
        return $this->user;
    }

    public function getLoggedFrom(): ?\DateTimeImmutable
    {
        return $this->loggedFrom;
    }

    public function getLoggedBefore(): ?\DateTimeImmutable
    {
        return $this->loggedBefore;
    }

    /**
     * @param array<mixed> $user
     *
     * @return array<string, string>
     */
    private static function normalizeUser(array $user): array
    {
        $normalized = [];

        foreach ($user as $field => $value) {
            if (!is_string($field) || 1 !== preg_match(self::USER_FIELD_PATTERN, $field)) {
                throw InvalidActivityLogFilterException::invalidUserField($field);
            }

            if (!is_string($value) && !is_int($value)) {
                throw InvalidActivityLogFilterException::invalidUserValue($field, $value);
            }

            $normalized[$field] = (string) $value;
        }

        return $normalized;
    }
}
