<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Locator;

use ChamberOrchestra\OpenApiDocBundle\Locator\Locator;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Action\SimpleAction;
use ChamberOrchestra\OpenApiDocBundle\Utils\ClassParser;
use PHPUnit\Framework\TestCase;

final class NestedLocatorTest extends TestCase
{
    public function testVisitsNestedPhpDirectoriesAndSkipsIrrelevantContents(): void
    {
        $root = \sys_get_temp_dir().'/nested-locator-'.\bin2hex(\random_bytes(8));
        \mkdir($root.'/action.php', 0700, true);
        $source = __DIR__.'/../../Fixtures/Action/SimpleAction.php';
        try {
            \copy($source, $root.'/action.php/Example.php');
            \copy($source, $root.'/Example.php.bak');
            \file_put_contents($root.'/Unrelated.php', '<?php #[Route] class Other {}');
            self::assertSame([SimpleAction::class], \iterator_to_array((new Locator(new ClassParser()))->locate($root), false));
        } finally {
            \unlink($root.'/action.php/Example.php');
            \unlink($root.'/Example.php.bak');
            \unlink($root.'/Unrelated.php');
            \rmdir($root.'/action.php');
            \rmdir($root);
        }
    }
}
