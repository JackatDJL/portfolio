<?php

namespace App\Fieldtypes;

use Statamic\Fieldtypes\Text;

final class TranslatedText extends Text
{
    protected $component = 'translated_text';
    protected $indexComponent = 'text';
}
