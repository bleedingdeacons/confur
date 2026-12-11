<?php

namespace Confur\Domain;

/**
 * Where a group's answers are in their lifecycle.
 *
 * The backing values are what the ACF "state" select stores, so a case can be
 * written straight to the field and read back with fromStored().
 */
enum AnswerState: string
{
    /**
     * Registered, but the group has not pressed Start on its answer page yet.
     * New registrations begin here; starting, or any save, moves it to Draft.
     */
    case NotStarted = 'Not Started';
    case Draft = 'Draft';
    case Complete = 'Complete';
    case Cancelled = 'Cancelled';

    /**
     * Read a stored value. Matching ignores case because older rows and the
     * admin list's own badge mapping use lower-case spellings, and treats a
     * hyphen or underscore as a space, so "not-started" (the badge's CSS
     * class) reads as Not Started. Anything empty or unrecognised is null —
     * callers decide what that means (most treat it as a draft, see orDraft()).
     */
    public static function fromStored(mixed $value): ?self
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $value = strtolower(trim(str_replace(['-', '_'], ' ', $value)));

        foreach (self::cases() as $case) {
            if (strtolower($case->value) === $value) {
                return $case;
            }
        }

        return null;
    }

    /**
     * A post with no recognisable state has not been completed: a draft.
     * Not Started is never inferred: only a post that stores it is one, so
     * registrations from before the state existed stay drafts.
     */
    public static function orDraft(mixed $value): self
    {
        return self::fromStored($value) ?? self::Draft;
    }
}
