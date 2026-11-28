<?php declare(strict_types=1);

namespace Yireo\CspWhitelistInlineJs\Test\Integration\Config;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\State;
use PHPUnit\Framework\TestCase;
use Yireo\CspWhitelistInlineJs\Config\Config;

/**
 * @magentoAppArea frontend
 */
class ProductionModeTest extends TestCase
{
    /**
     * @magentoConfigFixture csp_whitelist_inline_js/settings/mode all
     */
    public function testModeAllIsIgnoredInProductionModeWithoutEnvFlag()
    {
        $this->assertSame('custom', $this->getConfig([])->getMode());
    }

    /**
     * @magentoConfigFixture csp_whitelist_inline_js/settings/mode all
     */
    public function testModeAllIsUsedInProductionModeWithEnvFlag()
    {
        $env = ['csp_whitelist_inline_js' => ['allow_all_in_production' => 1]];
        $this->assertSame('all', $this->getConfig($env)->getMode());
    }

    /**
     * @magentoConfigFixture csp_whitelist_inline_js/settings/mode custom
     */
    public function testEnvFlagDoesNotEnableModeAll()
    {
        $env = ['csp_whitelist_inline_js' => ['allow_all_in_production' => 1]];
        $this->assertSame('custom', $this->getConfig($env)->getMode());
    }

    private function getConfig(array $env): Config
    {
        $objectManager = ObjectManager::getInstance();
        $appState = $this->createMock(State::class);
        $appState->method('getMode')->willReturn(State::MODE_PRODUCTION);

        return $objectManager->create(Config::class, [
            'appState' => $appState,
            'deploymentConfig' => $objectManager->create(DeploymentConfig::class, ['overrideData' => $env]),
        ]);
    }
}
