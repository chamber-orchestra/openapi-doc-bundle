<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Attribute;

/** Opt a plain DTO into Symfony's serializer/validator-aware schema generator. */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class JsonSchema
{
    /** @param list<string> $inputGroups @param list<string> $outputGroups @param list<string>|null $validationGroups */
    public function __construct(
        public array $inputGroups = [],
        public array $outputGroups = [],
        public ?array $validationGroups = null,
    ) {
    }
}
