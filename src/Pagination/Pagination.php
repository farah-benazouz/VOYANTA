<?php

namespace App\Pagination;

use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Une page de résultats : éléments, page courante, nombre de pages et total.
 *
 * @template T
 */
final class Pagination
{
    /**
     * @param list<T> $elements
     */
    private function __construct(
        public readonly array $elements,
        public readonly int $page,
        public readonly int $pages,
        public readonly int $total,
    ) {
    }

    /**
     * @param bool $jointureCollection true si la requête charge une collection (OneToMany) par jointure
     *
     * @return self<mixed>
     */
    public static function depuis(QueryBuilder $qb, int $page, int $parPage = 10, bool $jointureCollection = false): self
    {
        $parPage = max(1, $parPage);
        $page = max(1, $page);

        $paginator = new Paginator($qb, fetchJoinCollection: $jointureCollection);
        $total = \count($paginator);
        $pages = max(1, (int) ceil($total / $parPage));
        $page = min($page, $pages);

        $paginator->getQuery()
            ->setFirstResult(($page - 1) * $parPage)
            ->setMaxResults($parPage);

        return new self(iterator_to_array($paginator, false), $page, $pages, $total);
    }
}
