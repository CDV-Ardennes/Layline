<?php
declare(strict_types=1);

namespace App\Infrastructure\Reference;

/**
 * One of the definitions of the RCV: « Zone », « Route libre derrière et route libre devant ; engagement ».
 */
final readonly class Definition
{
    /**
     * @param string $key "def-zone", the anchor of the definition
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $markdown,
    ) {
    }
}
