<?php

namespace App\Fieldtypes;

use App\Support\I18n\Languages;
use Illuminate\Validation\Rule;
use Statamic\Fieldtypes\Select;

final class TargetLanguage extends Select
{
    protected $component = 'select';

    protected function getOptions(): array
    {
        return collect($this->languages())
            ->map(fn (string $label, string $code) => ['value' => $code, 'label' => $label])
            ->values()->all();
    }

    public function rules(): array
    {
        return ['array', Rule::in(array_keys($this->languages()))];
    }

    private function languages(): array
    {
        $languages = app(Languages::class)->catalog();
        unset($languages[Languages::SOURCE]);

        return array_intersect_key($languages, ['en' => true, 'ja' => true]) + $languages;
    }
}
