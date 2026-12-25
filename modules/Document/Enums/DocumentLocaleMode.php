<?php

declare(strict_types=1);

namespace Modules\Document\Enums;

enum DocumentLocaleMode: string
{
    case En = 'en';
    case Ur = 'ur';
    case Bilingual = 'bilingual';

    public function label(): string
    {
        return __("document::enums.locale_mode.{$this->value}");
    }

    public function htmlLang(): string
    {
        return $this === self::Ur ? 'ur' : 'en';
    }

    public function htmlDir(): string
    {
        return $this === self::Ur ? 'rtl' : 'ltr';
    }

    public function includesEnglish(): bool
    {
        return $this === self::En || $this === self::Bilingual;
    }

    public function includesUrdu(): bool
    {
        return $this === self::Ur || $this === self::Bilingual;
    }
}
