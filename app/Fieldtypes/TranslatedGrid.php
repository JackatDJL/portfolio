<?php

namespace App\Fieldtypes;

use Statamic\Fieldtypes\Grid;

final class TranslatedGrid extends Grid
{
    protected $component = 'translated_grid';
    protected $indexComponent = 'grid';
}
