<?php

namespace App\Enums;

/**
 * The kinds of record that make up a patient's history.
 *
 * Each register names its events in its own vocabulary. This enum is the one
 * place a type is given a label, an icon, a colour and the route that opens the
 * underlying record, so adding a new event type (a document, a prescription) is
 * a change in one place rather than in every screen that lists history.
 */
enum TimelineEventTypeEnum: string
{
    case VISIT = 'visit';
    case FOLLOW_UP = 'follow_up';
    case SURVEY = 'survey';
    case COMPLAINT = 'complaint';

    /**
     * What one event of this type is called.
     */
    public function label(): string
    {
        return match ($this) {
            self::VISIT => 'زيارة سريرية',
            self::FOLLOW_UP => 'متابعة',
            self::SURVEY => 'استبيان رضا',
            self::COMPLAINT => 'شكوى',
        };
    }

    /**
     * What a group of events of this type is called.
     *
     * A count is written as "label: number" rather than "number label", because
     * Arabic plural forms change with the number and a fixed plural beside a
     * count of one reads as a mistake.
     */
    public function pluralLabel(): string
    {
        return match ($this) {
            self::VISIT => 'زيارات',
            self::FOLLOW_UP => 'متابعات',
            self::SURVEY => 'استبيانات',
            self::COMPLAINT => 'شكاوى',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::VISIT => '🏥',
            self::FOLLOW_UP => '🩺',
            self::SURVEY => '⭐',
            self::COMPLAINT => '🚨',
        };
    }

    /**
     * The palette this type is drawn in. The view resolves it to classes.
     */
    public function tone(): string
    {
        return match ($this) {
            self::VISIT => 'teal',
            self::FOLLOW_UP => 'amber',
            self::SURVEY => 'emerald',
            self::COMPLAINT => 'rose',
        };
    }

    /**
     * The route that opens the record this entry stands for.
     */
    public function routeName(): string
    {
        return match ($this) {
            self::VISIT => 'visits.show',
            self::FOLLOW_UP => 'follow_ups.show',
            self::SURVEY => 'surveys.show',
            self::COMPLAINT => 'complaints.show',
        };
    }
}
