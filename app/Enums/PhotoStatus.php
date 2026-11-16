<?php

namespace App\Enums;

/**
 * Nuotraukos būsena. Keičia ją tik App\Services\PhotoTransitions.
 */
enum PhotoStatus: string
{
    case Uploading = 'uploading';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
    case Rejected = 'rejected';

    /**
     * Ar originalas jau priimtas: objektas saugykloje patikrintas ir įskaitytas į paskyros apimtį.
     */
    public function isStored(): bool
    {
        return $this === self::Processing || $this === self::Ready;
    }

    /**
     * @return list<self>
     */
    public static function stored(): array
    {
        return [self::Processing, self::Ready];
    }
}
