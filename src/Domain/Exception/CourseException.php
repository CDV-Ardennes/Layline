<?php
declare(strict_types=1);

namespace App\Domain\Exception;

final class CourseException extends \DomainException implements Exception
{
    /**
     * @param list<string> $marks
     */
    public static function unknownMark(string $label, string $shape, array $marks): self
    {
        return new self(\sprintf('Marque inconnue « %s » pour le parcours %s : %s, leurs marques de dégagement (« 1a ») ou leurs portes (« 2t/2b »).', $label, $shape, implode(', ', $marks)));
    }

    public static function laps(int $laps, int $min, int $max): self
    {
        return new self(\sprintf('Nombre de tours impossible : %d (de %d à %d).', $laps, $min, $max));
    }

    public static function emptyOrder(): self
    {
        return new self('Un parcours passe au moins une marque.');
    }

    public static function emptyName(): self
    {
        return new self('Un parcours a un nom (« L2 », « Trapèze intérieur »).');
    }
}
