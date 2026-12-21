<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema;

use ChamberOrchestra\OpenApiDocBundle\Attribute\JsonSchema;
use ChamberOrchestra\OpenApiDocBundle\Attribute\Property;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

#[JsonSchema]
final class OptInSchemaDto
{
    #[SerializedName('book_title')]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 40)]
    #[Property(attr: ['description' => 'A title'])]
    public string $title;

    #[Ignore]
    public string $ignored = '';

    private string $secret = '';

    public function getSecret(): string
    {
        return $this->secret;
    }
}
