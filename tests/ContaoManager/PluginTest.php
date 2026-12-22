<?php

declare(strict_types=1);

/*
 * This file is part of Contao Files Recycle Bin.
 *
 * (c) plakart GmbH & Co. KG (https://plakart.de)
 * author Jannik Nölke (https://jaynoe.de)
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plakart\ContaoFilesRecycleBinBundle\Tests\ContaoManager;

use Contao\CoreBundle\ContaoCoreBundle;
use Contao\ManagerPlugin\Bundle\Config\BundleConfig;
use Contao\ManagerPlugin\Bundle\Parser\ParserInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\RouteCollection;
use Plakart\ContaoFilesRecycleBinBundle\ContaoFilesRecycleBinBundle;
use Plakart\ContaoFilesRecycleBinBundle\ContaoManager\Plugin;

class PluginTest extends TestCase
{
    public function testLoadsTheBundleAfterTheCoreBundle(): void
    {
        $bundles = (new Plugin())->getBundles($this->createStub(ParserInterface::class));

        $this->assertCount(1, $bundles);
        $this->assertInstanceOf(BundleConfig::class, $bundles[0]);
        $this->assertSame(ContaoFilesRecycleBinBundle::class, $bundles[0]->getName());
        $this->assertSame([ContaoCoreBundle::class], $bundles[0]->getLoadAfter());
    }

    public function testLoadsTheRoutes(): void
    {
        $collection = new RouteCollection();

        $loader = $this->createMock(LoaderInterface::class);
        $loader->expects($this->once())->method('load')->with($this->stringEndsWith('/config/routes.yaml'))->willReturn($collection);

        $resolver = $this->createStub(LoaderResolverInterface::class);
        $resolver->method('resolve')->willReturn($loader);

        $this->assertSame($collection, (new Plugin())->getRouteCollection($resolver, $this->createStub(KernelInterface::class)));
    }
}
