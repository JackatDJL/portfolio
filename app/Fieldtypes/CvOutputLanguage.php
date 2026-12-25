<?php

namespace App\Fieldtypes;

use App\Support\I18n\Languages;
use Illuminate\Validation\Rule;
use Statamic\Fieldtypes\Select;

final class CvOutputLanguage extends Select
{
    protected $component = 'select';

    protected function getOptions(): array
    {
        $languages = app(Languages::class);
        $catalog = $languages->catalog();
        $available = array_unique([Languages::SOURCE, ...$languages->targets(), $this->field()?->value()]);

        return collect($available)->filter(fn ($code) => isset($catalog[$code]))
            ->map(fn (string $code) => ['value' => $code, 'label' => $catalog[$code]])
            ->values()->all();
    }

    public function rules(): array
    {
        return [Rule::in(array_keys(app(Languages::class)->catalog()))];
    }
}
