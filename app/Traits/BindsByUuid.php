<?php

namespace App\Traits;

trait BindsByUuid
{
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * Numeric segments fall back to the primary key, so links built before the
     * switch (stored notification urls, bookmarks) keep resolving.
     */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        // A numeric segment can never be a uuid, and MariaDB's native uuid column
        // rejects a bigint comparison, so query the key directly instead.
        if ($field === null && ctype_digit((string) $value)) {
            return $query->whereKey((int) $value);
        }

        return parent::resolveRouteBindingQuery($query, $value, $field);
    }
}
