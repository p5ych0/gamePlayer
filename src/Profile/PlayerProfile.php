<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\Profile;

use DomainException;
use InvalidArgumentException;
use P5ych0\GamePlayer\Identity\PlayerId;

final readonly class PlayerProfile
{
    public function __construct(public PlayerId $id, public string $displayName, public ProfileStatus $status = ProfileStatus::Active)
    {
        if (trim($displayName) === '' || strlen($displayName) > 200 || !mb_check_encoding($displayName, 'UTF-8')
            || preg_match('/[\x00-\x1f\x7f]/', $displayName) === 1
        ) {
            throw new InvalidArgumentException('A profile requires a printable display name.');
        }
    }

    public function requireActive(): void
    {
        if ($this->status !== ProfileStatus::Active) {
            throw new DomainException('The profile cannot begin a new participation or transfer.');
        }
    }

    public function publicView(): PublicProfile
    {
        return new PublicProfile($this->id, $this->displayName, $this->status);
    }

    public function toArray(): array
    {
        return ['id' => $this->id->value, 'display_name' => $this->displayName, 'status' => $this->status->value];
    }

    public static function fromArray(array $value): self
    {
        return new self(new PlayerId($value['id']), $value['display_name'], ProfileStatus::from($value['status']));
    }
}
