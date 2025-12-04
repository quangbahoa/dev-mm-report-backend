<?php
declare(strict_types=1);

namespace app\internal\tree;

/**
 * @template T
 * @template ID
 */
final class Tree
{
    const DEFAULT_TO_ARRAY_CHILDREN_KEY = 'children';

    private array $nodes;
    /**
     * @var callable
     */
    private $isNodeParent;
    /**
     * @var callable
     */
    private $isFirstNode;

    private \stdClass $rootNode;

    private \SplObjectStorage $_parentIndex;

    /**
     * @param array $nodes
     * @param callable(T):bool $isFirstNode
     * @param callable(T $node, T $parent):bool $isNodeParent
     */
    public function __construct(array $nodes, callable $isFirstNode, callable $isNodeParent)
    {
        $this->nodes        = $nodes;
        $this->isFirstNode  = $isFirstNode;
        $this->isNodeParent = $isNodeParent;

        $this->rootNode = new \stdClass();
    }

    /**
     * @param callable $callback
     * @param string $childrenKey
     * @param int $initialLevel
     * @return T[]
     */
    public function toArray(callable $callback, string $childrenKey = self::DEFAULT_TO_ARRAY_CHILDREN_KEY, int $initialLevel = 1): array
    {
        $nodes = $this->childNodes();

        if (empty($nodes)) {
            return [];
        }

        $each = function ($node, $level) use ($callback, $childrenKey, &$each) {
            $data = $callback($node, $level);
            $children = $this->childNodes($node);
            if (empty($children)) {
                return $data;
            }
            $data[$childrenKey] = array_reduce($children, fn (array $carry, $node) => array_merge($carry, [$each($node, $level + 1)]), []);

            return $data;
        };

        return array_reduce($nodes, fn (array $carry, $node) => array_merge($carry, [$each($node, $initialLevel)]), []);
    }

    /**
     * @param T $node
     * @return void
     */
    public function childNodes($node = null): array
    {
        if ($node === null) {
            $node = $this->rootNode;
        }

        return $this->parentIndex()[$node] ?? [];
    }

    private function parentIndex(): \SplObjectStorage
    {
        if (isset($this->_parentIndex)) {
            return $this->_parentIndex;
        }

        $parentIndex = new \SplObjectStorage();

        $nodes = $this->nodes;
        // 获取所有的一级节点
        $firstNodes = array_filter($nodes, $this->isFirstNode);

        if (empty($firstNodes)) {
            $this->_parentIndex = $parentIndex;
            return $parentIndex;
        }

        $parentIndex[$this->rootNode] = array_values($firstNodes);
        $nodes                        = array_diff_key($nodes, $firstNodes);

        $parentNodes = $firstNodes;
        while (!empty($parentNodes)) {
            $allChildNodes = [];
            foreach ($parentNodes as $parentNode) {
                $childNodes = array_filter(
                    $nodes,
                    fn($node) => call_user_func($this->isNodeParent, $node, $parentNode)
                );
                if (empty($childNodes)) {
                    continue;
                }

                $parentIndex[$parentNode] = array_values($childNodes);
                $nodes                    = array_diff_key($nodes, $childNodes);
                $allChildNodes            = array_merge($allChildNodes, $childNodes);
            }

            $parentNodes = $allChildNodes;
        }

        $this->_parentIndex = $parentIndex;
        return $parentIndex;
    }
}