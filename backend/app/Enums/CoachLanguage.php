<?php

namespace App\Enums;

/**
 * The supported Coach language catalog (FR-019; contracts §8.1; research R11): BCP 47 codes with English
 * labels. Extended by adding cases; stored as VARCHAR(8), so no schema change is needed.
 */
enum CoachLanguage: string
{
    case Filipino = 'fil';
    case Cebuano = 'ceb';
    case Hiligaynon = 'hil';
    case Ilocano = 'ilo';
    case Waray = 'war';
    case Kapampangan = 'pam';
    case Bikol = 'bik';
    case Pangasinan = 'pag';
    case English = 'en';
    case MandarinChinese = 'cmn';
    case Japanese = 'ja';
    case Korean = 'ko';
    case Spanish = 'es';
    case French = 'fr';
    case German = 'de';
    case Arabic = 'ar';

    public function label(): string
    {
        return match ($this) {
            self::Filipino => 'Filipino',
            self::Cebuano => 'Cebuano',
            self::Hiligaynon => 'Hiligaynon',
            self::Ilocano => 'Ilocano',
            self::Waray => 'Waray',
            self::Kapampangan => 'Kapampangan',
            self::Bikol => 'Bikol',
            self::Pangasinan => 'Pangasinan',
            self::English => 'English',
            self::MandarinChinese => 'Mandarin Chinese',
            self::Japanese => 'Japanese',
            self::Korean => 'Korean',
            self::Spanish => 'Spanish',
            self::French => 'French',
            self::German => 'German',
            self::Arabic => 'Arabic',
        };
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_column(self::cases(), 'value');
    }
}
