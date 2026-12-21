<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\JsonSchema;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Extension;
use ChamberOrchestra\OpenApiDocBundle\Attribute\JsonSchema;
use ChamberOrchestra\OpenApiDocBundle\Attribute\Property;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Form\SimpleFormType;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View\NullableView;

#[JsonSchema]
#[Extension('x-owner', 'nested')]
final class NestedSchemaDto
{
    #[Property(attr: ['description' => 'A child'])]
    public ?UnmarkedSchemaDto $child = null;
    public ?self $next = null;
    /** @var list<UnmarkedSchemaDto> */
    public array $children = [];
    public NullableView $view;
    public SimpleFormType $form;
}
