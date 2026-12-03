<?php

namespace App\Models\Concerns;

/**
 * Remembers which models came from the same query so a normalization helper can load
 * their child rows together (one query for the whole list instead of one per model).
 */
trait TracksResultSet
{
    /** @var \ArrayObject|null */
    public ?\ArrayObject $resultSiblings = null;

    public function newCollection(array $models = [])
    {
        if (count($models) > 1) {
            $group = new \ArrayObject($models);
            foreach ($models as $model) {
                if (in_array(TracksResultSet::class, class_uses_recursive($model), true)) {
                    $model->resultSiblings = $group;
                }
            }
        }

        return parent::newCollection($models);
    }
}
