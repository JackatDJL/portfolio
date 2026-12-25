<?php

namespace App\Fieldtypes;

use Illuminate\Validation\Rule;
use Statamic\Fieldtypes\Select;

final class TranslationModel extends Select
{
    protected $component = 'select';

    protected function getOptions(): array
    {
        return array_map(
            fn (string $model) => ['value' => $model, 'label' => $model],
            config('portfolio-i18n.openrouter_models'),
        );
    }

    public function rules(): array
    {
        return [Rule::in(config('portfolio-i18n.openrouter_models'))];
    }
}
