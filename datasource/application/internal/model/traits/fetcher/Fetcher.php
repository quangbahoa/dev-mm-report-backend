<?php
declare(strict_types=1);

namespace app\internal\model\traits\fetcher;

use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Model;

/**
 * @template T
 */
final class Fetcher
{
    private Model $model;
    private array $ids;
    private array $with     = [];
    private bool  $_fetched = false;
    private array $_items;

    /**
     * @param Model $model
     * @param int ...$ids
     */
    public function __construct(Model $model, int ...$ids)
    {
        $this->model = $model;
        $this->ids   = $ids;
    }

    /**
     * 预载入
     * @param array $with
     * @return $this
     */
    public function with(array $with): self
    {
        $this->with = array_merge_recursive($this->with, $with);
        return $this;
    }

    /**
     * @return T[]
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws DataNotFoundException
     */
    public function all(): array
    {
        return array_values($this->items());
    }

    /**
     * @return int
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function count(): int
    {
        return count($this->items());
    }

    /**
     * @param int $id
     * @return bool
     * @throws ModelNotFoundException
     * @throws DbException
     * @throws DataNotFoundException
     */
    public function exists(int $id): bool
    {
        return isset($this->items()[$id]);
    }

    /**
     * @param int $id
     * @return T|null
     * @throws ModelNotFoundException
     * @throws DbException
     * @throws DataNotFoundException
     */
    public function fetch(int $id): ?Model
    {
        return $this->items()[$id] ?? null;
    }

    /**
     * @return array<int, T>
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws DataNotFoundException
     */
    private function items(): array
    {
        if (count($this->ids) === 0) {
            return [];
        }

        if ($this->_fetched === false) {
            $this->_fetched = true;

            $this->_items = array_reduce(
            // (array)$this->model->with($this->with)->whereIn('id', array_unique($this->ids))->select(),
                (array)$this->model->with($this->with)->select(array_unique($this->ids)),
                function ($carry, $item) {
                    $carry[$item->getAttr('id')] = $item;
                    return $carry;
                },
                []
            );
        }

        return $this->_items;
    }
}
