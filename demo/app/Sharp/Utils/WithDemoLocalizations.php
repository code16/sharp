<?php

namespace App\Sharp\Utils;

trait WithDemoLocalizations
{
    public function getDataLocalizations(): array
    {
        return ['en', 'fr'];
    }
}
