<?php

namespace App\Services;

use Illuminate\Auth\EloquentUserProvider;

/** Knows who is logged in without asking the database on every page and every uploaded file. */
class RememberedUsers extends EloquentUserProvider
{
    public function retrieveById($identifier)
    {
        $attributes = Remembered::get("user:$identifier", fn () => parent::retrieveById($identifier)?->getAttributes());

        return $attributes ? $this->createModel()->newFromBuilder($attributes) : null;
    }
}
