<?php

namespace App\Models;

class Sorteerlaan extends Region
{
    public function provincie(): string
    {
        return $this->name;
    }

    public function rayon(): string
    {
        return $this->sorting_bin;
    }
}
