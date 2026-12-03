<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Normalization helpers used by the Eloquent models, so the database can be stored in normal form while
 * controllers, casts and the API keep reading and writing the same attribute names.
 *
 *  - childTables(): first / fourth normal form. A repeating group that used to be a JSON column is
 *    stored as rows of a child table (see HasChildTableLists notes below).
 *  - splitTables(): third normal form / BCNF. A group of columns that depends on one sub-process is
 *    stored in its own one-to-one table and loaded lazily, one query for a whole result set.
 *
 * childTables() entry:
 *   'attribute' => ['table' => 'child', 'fk' => 'parent_id', 'kind' => 'scalar'|'map'|'rows',
 *                   'value' => 'col', 'key' => 'col', 'columns' => [...], 'casts' => [...], 'nested' => [...]]
 * splitTables() entry:
 *   'group' => ['table' => 'child', 'fk' => 'parent_key', 'attributes' => ['old_attribute' => 'child_column']]
 */
trait NormalizesColumns
{
    use TracksResultSet;

    /** @var array<string, mixed> child-list values assigned but not yet written */
    protected array $pendingChildLists = [];

    /** @var array<string, mixed> child-list values already read */
    protected array $loadedChildLists = [];

    /** @var array<string, bool> split groups whose child row has been merged into the attributes */
    protected array $splitLoaded = [];

    public function getAttribute($key)
    {
        if (is_string($key)) {
            if ($this->isChildList($key)) {
                return $this->readChildList($key);
            }
            if ($group = $this->splitGroupOf($key)) {
                $this->loadSplit($group);
            }
        }

        return parent::getAttribute($key);
    }

    public function setAttribute($key, $value)
    {
        if (is_string($key)) {
            if ($this->isChildList($key)) {
                $this->pendingChildLists[$key] = $value;
                unset($this->loadedChildLists[$key]);

                return $this;
            }
            if ($group = $this->splitGroupOf($key)) {
                $this->loadSplit($group);
            }
        }

        return parent::setAttribute($key, $value);
    }

    public function attributesToArray()
    {
        $this->loadAllSplits();
        $array = parent::attributesToArray();
        foreach (array_keys($this->childTables()) as $key) {
            if (! in_array($key, $this->getHidden(), true)) {
                $array[$key] = $this->readChildList($key);
            }
        }

        return $array;
    }

    public function refresh()
    {
        $this->loadedChildLists = [];
        $this->pendingChildLists = [];
        $this->splitLoaded = [];
        foreach ($this->splitKeys() as $key) {
            unset($this->attributes[$key], $this->original[$key]);
        }

        return parent::refresh();
    }

    protected function childTables(): array
    {
        return [];
    }

    public static function bootNormalizesColumns(): void
    {
        static::saved(function ($model) {
            $model->flushChildLists();
            $model->flushSplits();
        });
        static::deleting(function ($model) {
            // Child rows are removed by the foreign key cascade; just forget the cache.
            $model->loadedChildLists = [];
        });
    }

    protected function isChildList(string $key): bool
    {
        return array_key_exists($key, $this->childTables());
    }

    protected function readChildList(string $key)
    {
        if (array_key_exists($key, $this->pendingChildLists)) {
            return $this->pendingChildLists[$key];
        }
        if (! $this->exists) {
            return null;
        }
        if (! array_key_exists($key, $this->loadedChildLists)) {
            $targets = [$this];
            foreach ($this->resultSiblings ?? [] as $sibling) {
                if ($sibling !== $this && $sibling->exists && ! array_key_exists($key, $sibling->loadedChildLists) && ! array_key_exists($key, $sibling->pendingChildLists)) {
                    $targets[] = $sibling;
                }
            }
            $ids = array_map(fn ($m) => $m->getKey(), $targets);
            $loaded = $this->loadBatch($this->childTables()[$key], $ids);
            foreach ($targets as $model) {
                $model->loadedChildLists[$key] = $loaded[$model->getKey()] ?? null;
            }
        }

        return $this->loadedChildLists[$key];
    }

    /** One query for every parent id; returns [parentId => list|null]. */
    private function loadBatch(array $spec, array $parentIds): array
    {
        $rows = DB::table($spec['table'])->whereIn($spec['fk'], $parentIds)->orderBy($spec['order'] ?? 'id')->get();
        $grouped = $rows->groupBy($spec['fk']);
        $nested = [];
        if ($spec['kind'] === 'rows') {
            foreach ($spec['nested'] ?? [] as $name => $nestedSpec) {
                $nested[$name] = $this->loadBatch($nestedSpec, $rows->pluck($spec['pk'] ?? 'id')->all());
            }
        }
        $names = [];
        if (isset($spec['derive']) && $rows->isNotEmpty()) {
            $names = DB::table('users')->whereIn('id', $rows->pluck('user_id')->filter()->unique()->all())->pluck('name', 'id')->all();
        }
        $out = [];
        foreach ($grouped as $parent => $list) {
            switch ($spec['kind']) {
                case 'scalar':
                    $out[$parent] = $list->pluck($spec['value'])->map(fn ($v) => $this->castChild($v, $spec['cast'] ?? null))->values()->all();
                    break;
                case 'map':
                    $map = [];
                    foreach ($list as $row) {
                        $map[$row->{$spec['key']}] = isset($spec['json']) ? json_decode($row->{$spec['value']}, true) : $row->{$spec['value']};
                    }
                    $out[$parent] = $map;
                    break;
                default:
                    $items = [];
                    foreach ($list as $row) {
                        $item = [];
                        foreach ($spec['columns'] as $alias => $column) {
                            $name = is_int($alias) ? $column : $alias;
                            $item[$name] = $this->castChild($row->{$column}, $spec['casts'][$name] ?? null);
                        }
                        foreach ($nested as $name => $byRow) {
                            $item[$name] = $byRow[$row->{$spec['pk'] ?? 'id'}] ?? [];
                        }
                        if (isset($spec['derive'])) {
                            $item = ($spec['derive'])($item, $row, $names);
                        }
                        $items[] = $item;
                    }
                    $out[$parent] = $items;
            }
        }

        return $out;
    }

    private function castChild($value, ?string $cast)
    {
        return match ($cast) {
            'bool' => (bool) $value,
            'int' => $value === null ? null : (int) $value,
            default => $value,
        };
    }

    public function flushChildLists(): void
    {
        foreach ($this->pendingChildLists as $key => $value) {
            $spec = $this->childTables()[$key];
            DB::table($spec['table'])->where($spec['fk'], $this->getKey())->delete();
            $this->writeChildRows($spec, $this->getKey(), $value);
        }
        $this->pendingChildLists = [];
        $this->loadedChildLists = [];
    }

    private function writeChildRows(array $spec, $parentId, $value): void
    {
        if (empty($value)) {
            return;
        }
        $now = now();
        switch ($spec['kind']) {
            case 'scalar':
                foreach (array_values((array) $value) as $v) {
                    DB::table($spec['table'])->insert([$spec['fk'] => $parentId, $spec['value'] => $v] + (($spec['timestamps'] ?? false) ? ['created_at' => $now] : []));
                }
                break;
            case 'map':
                foreach ((array) $value as $k => $v) {
                    DB::table($spec['table'])->insert([$spec['fk'] => $parentId, $spec['key'] => $k, $spec['value'] => isset($spec['json']) ? json_encode($v) : $v]);
                }
                break;
            default:
                foreach (array_values((array) $value) as $item) {
                    $row = [$spec['fk'] => $parentId];
                    foreach ($spec['columns'] as $alias => $column) {
                        $name = is_int($alias) ? $column : $alias;
                        $row[$column] = $item[$name] ?? null;
                    }
                    if (isset($spec['prepare'])) {
                        $row = ($spec['prepare'])($row, $item);
                    }
                    $id = DB::table($spec['table'])->insertGetId($row, $spec['pk'] ?? 'id');
                    foreach ($spec['nested'] ?? [] as $name => $nested) {
                        $this->writeChildRows($nested, $id, $item[$name] ?? []);
                    }
                }
        }
    }
    protected function splitTables(): array
    {
        return [];
    }

    protected function splitGroupOf(string $key): ?string
    {
        foreach ($this->splitTables() as $group => $spec) {
            if (array_key_exists($key, $spec['attributes'])) {
                return $group;
            }
        }

        return null;
    }

    protected function splitKeys(): array
    {
        $keys = [];
        foreach ($this->splitTables() as $spec) {
            array_push($keys, ...array_keys($spec['attributes']));
        }

        return $keys;
    }

    protected function loadSplit(string $group): void
    {
        if (($this->splitLoaded[$group] ?? false) || ! $this->exists) {
            $this->splitLoaded[$group] = true;

            return;
        }
        $spec = $this->splitTables()[$group];
        $targets = [$this];
        foreach ($this->resultSiblings ?? [] as $sibling) {
            if ($sibling !== $this && $sibling->exists && ! ($sibling->splitLoaded[$group] ?? false)) {
                $targets[] = $sibling;
            }
        }
        $rows = DB::table($spec['table'])->whereIn($spec['fk'], array_map(fn ($m) => $m->getKey(), $targets))->get()->keyBy($spec['fk']);
        foreach ($targets as $model) {
            $row = $rows->get($model->getKey());
            foreach ($spec['attributes'] as $attribute => $column) {
                $value = $row?->{$column};
                if (! array_key_exists($attribute, $model->attributes)) {
                    $model->attributes[$attribute] = $value;
                    $model->original[$attribute] = $value;
                }
            }
            $model->splitLoaded[$group] = true;
        }
    }

    protected function loadAllSplits(): void
    {
        foreach (array_keys($this->splitTables()) as $group) {
            $this->loadSplit($group);
        }
    }

    public function getDirty()
    {
        return array_diff_key(parent::getDirty(), array_flip($this->splitKeys()));
    }

    protected function getAttributesForInsert()
    {
        return array_diff_key(parent::getAttributesForInsert(), array_flip($this->splitKeys()));
    }

    public function flushSplits(): void
    {
        foreach ($this->splitTables() as $group => $spec) {
            $changed = [];
            foreach ($spec['attributes'] as $attribute => $column) {
                if (! array_key_exists($attribute, $this->attributes)) {
                    continue;
                }
                $new = $this->attributes[$attribute];
                $old = $this->original[$attribute] ?? null;
                if ($this->wasRecentlyCreated ? $new !== null : $new !== $old) {
                    $changed[$column] = $new;
                }
            }
            if ($changed) {
                DB::table($spec['table'])->updateOrInsert([$spec['fk'] => $this->getKey()], $changed);
            }
            if ($this->wasRecentlyCreated || ! empty($changed)) {
                $this->splitLoaded[$group] = true;
            }
        }
    }
}
