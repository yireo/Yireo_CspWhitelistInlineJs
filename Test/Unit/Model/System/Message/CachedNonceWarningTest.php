<?php declare(strict_types=1);

namespace Yireo\CspWhitelistInlineJs\Test\Unit\Model\System\Message;

use Magento\Framework\App\Cache\StateInterface as CacheState;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Notification\MessageInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;
use Yireo\CspUtilities\Config\Config as CspUtilitiesConfig;
use Yireo\CspWhitelistInlineJs\Model\System\Message\CachedNonceWarning;

class CachedNonceWarningTest extends TestCase
{
    /**
     * @dataProvider getDisplayConditions
     */
    public function testIsDisplayed(
        bool $nonces,
        bool $fullPageCache,
        int $cachingApplication,
        bool $regenerator,
        bool $expected
    ): void {
        $message = $this->getMessage($nonces, $fullPageCache, $cachingApplication, $regenerator);
        $this->assertSame($expected, $message->isDisplayed());
    }

    public static function getDisplayConditions(): array
    {
        return [
            'hashes' => [false, true, 2, false, false],
            'no full page cache' => [true, false, 2, false, false],
            'built-in cache without regenerator' => [true, true, 1, false, true],
            'built-in cache with regenerator' => [true, true, 1, true, false],
            'varnish without regenerator' => [true, true, 2, false, true],
            'varnish with regenerator' => [true, true, 2, true, true],
        ];
    }

    public function testTextForVarnishRecommendsHashMode(): void
    {
        $text = $this->getMessage(true, true, 2, false)->getText();
        $this->assertStringContainsString('Varnish', $text);
        $this->assertStringContainsString('hashes', $text);
        $this->assertStringNotContainsString('shared between visitors', $text);
        $this->assertStringNotContainsString('Yireo_PageCacheCspNonceRegenerator', $text);
    }

    public function testTextForBuiltInCacheRecommendsRegenerator(): void
    {
        $text = $this->getMessage(true, true, 1, false)->getText();
        $this->assertStringContainsString('Yireo_PageCacheCspNonceRegenerator', $text);
        $this->assertStringContainsString('hashes', $text);
        $this->assertStringNotContainsString('Varnish', $text);
    }

    public function testIsOnlyANotice(): void
    {
        $message = $this->getMessage(true, true, 1, false);
        $this->assertSame(MessageInterface::SEVERITY_NOTICE, $message->getSeverity());
        $this->assertSame('yireo_csp_whitelist_inline_js_cached_nonce', $message->getIdentity());
    }

    private function getMessage(
        bool $nonces,
        bool $fullPageCache,
        int $cachingApplication,
        bool $regenerator
    ): CachedNonceWarning {
        $cspUtilitiesConfig = $this->createMock(CspUtilitiesConfig::class);
        $cspUtilitiesConfig->method('generateNonces')->willReturn($nonces);

        $cacheState = $this->createMock(CacheState::class);
        $cacheState->method('isEnabled')->with('full_page')->willReturn($fullPageCache);

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')
            ->with('system/full_page_cache/caching_application', ScopeInterface::SCOPE_STORE)
            ->willReturn((string)$cachingApplication);

        $moduleManager = $this->createMock(ModuleManager::class);
        $moduleManager->method('isEnabled')->with('Yireo_PageCacheCspNonceRegenerator')->willReturn($regenerator);

        return new CachedNonceWarning($cspUtilitiesConfig, $cacheState, $scopeConfig, $moduleManager);
    }
}
