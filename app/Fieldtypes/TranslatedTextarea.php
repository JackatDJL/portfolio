<?php

namespace App\Fieldtypes;

use Statamic\Fieldtypes\Textarea;

final class TranslatedTextarea extends Textarea
{
    protected $component = 'translated_textarea';
    protected $indexComponent = 'textarea';
}
