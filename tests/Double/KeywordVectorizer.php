<?php
declare(strict_types=1);

namespace App\Tests\Double;

use Symfony\AI\Platform\Vector\Vector;
use Symfony\AI\Store\Document\EmbeddableDocumentInterface;
use Symfony\AI\Store\Document\VectorDocument;
use Symfony\AI\Store\Document\VectorDocumentInterface;
use Symfony\AI\Store\Document\VectorizerInterface;

/**
 * Deterministic embeddings for tests: one dimension per keyword, padded to the store's 1024 dimensions.
 */
final class KeywordVectorizer implements VectorizerInterface
{
    private const array KEYWORDS = ['marque', 'zone', 'vent', 'route', 'finit', 'concurrent'];
    private const int DIMENSIONS = 1024;

    public function vectorize(string|\Stringable|EmbeddableDocumentInterface|array $values, array $options = []): Vector|VectorDocumentInterface|array
    {
        if (\is_array($values)) {
            return array_map(fn ($value) => $this->vectorize($value, $options), $values);
        }
        if ($values instanceof EmbeddableDocumentInterface) {
            $content = $values->getContent();
            if (!\is_string($content)) {
                throw new \InvalidArgumentException('Only text documents can be vectorized.');
            }

            return new VectorDocument($values->getId(), $this->embed($content), $values->getMetadata());
        }

        return $this->embed((string) $values);
    }

    private function embed(string $text): Vector
    {
        $text = mb_strtolower($text);
        $vector = array_fill(0, self::DIMENSIONS, 0.0);
        foreach (self::KEYWORDS as $i => $keyword) {
            $vector[$i] = (float) substr_count($text, $keyword);
        }
        $vector[self::DIMENSIONS - 1] = 0.1; // never a zero vector (cosine distance)

        return new Vector(array_values($vector));
    }
}
