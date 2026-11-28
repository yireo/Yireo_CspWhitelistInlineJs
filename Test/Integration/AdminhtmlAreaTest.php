<?php declare(strict_types=1);

namespace Yireo\CspWhitelistInlineJs\Test\Integration;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Event\ConfigInterface;
use Magento\Framework\View\Element\Template;
use Magento\TestFramework\Interception\PluginList;
use PHPUnit\Framework\TestCase;

/**
 * @magentoAppArea adminhtml
 */
class AdminhtmlAreaTest extends TestCase
{
    public function testPluginIsNotRegisteredInAdminhtml()
    {
        $plugins = ObjectManager::getInstance()->get(PluginList::class)->get(Template::class, []);
        $this->assertArrayNotHasKey('Yireo_CspWhitelistInlineJs::addCspInlineScripts', $plugins);
    }

    public function testObserverIsNotRegisteredInAdminhtml()
    {
        $observers = ObjectManager::getInstance()->get(ConfigInterface::class)
            ->getObservers('controller_front_send_response_before');
        $this->assertArrayNotHasKey('Yireo_CspWhitelistInlineJs::writeLogs', $observers);
    }
}
