<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Utils;

class ClassParser
{
    /**
     * Returns namespaced class in file and null if there is no class.
     *
     * @param string|null $source already-read contents of $file; avoids reading it twice
     */
    public function extractClass(string $file, ?string $source = null): ?string
    {
        $namespace = '';
        $tokens = \PhpToken::tokenize($source ?? \file_get_contents($file));
        $tokenCount = \count($tokens);

        for ($i = 0; $i < $tokenCount; ++$i) {
            if (\T_NAMESPACE === $tokens[$i]->id) {
                for ($j = $i + 1; $j < $tokenCount; ++$j) {
                    if (\T_NAME_QUALIFIED === $tokens[$j]->id || \T_STRING === $tokens[$j]->id) {
                        $namespace = $tokens[$j]->text;
                        break;
                    }
                }
            }

            if (\T_CLASS === $tokens[$i]->id && \T_DOUBLE_COLON !== $tokens[$i - 1]->id) {
                for ($j = $i + 1; $j < $tokenCount; ++$j) {
                    if ($tokens[$j]->isIgnorable()) {
                        continue;
                    }

                    if (\T_STRING === $tokens[$j]->id) {
                        return $namespace.'\\'.$tokens[$j]->text;
                    }

                    break;
                }
            }
        }

        return null;
    }
}
