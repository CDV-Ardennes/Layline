<?php
declare(strict_types=1);

namespace App\Domain\Service;

interface ReferenceCheck
{
    /**
     * The references an answer cites that do not exist (« RCV 99.9 », « Cas 999 »): usually invented by the model.
     *
     * @return list<string> as the answer writes them
     */
    public function unknown(string $answer): array;
}
