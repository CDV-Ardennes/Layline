<?php
declare(strict_types=1);

namespace App\Domain\RaceDocument;

/**
 * One alternative wording of a clause ("**Option 2** : …"), exclusive of the other options of its group.
 */
final readonly class TemplateOption
{
    /**
     * @param string $id      clause key and label: "14.3/2", "4.2/grade 5"
     * @param string $group   options of a group exclude each other: clause key and marker prefix ("4.2 4.2.1")
     * @param string $excerpt start of the option text
     */
    public function __construct(
        public string $id,
        public string $group,
        public string $label,
        public string $excerpt,
    ) {
    }
}
