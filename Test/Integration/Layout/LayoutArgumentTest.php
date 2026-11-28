<?php declare(strict_types=1);

namespace Yireo\CspWhitelistInlineJs\Test\Integration\Layout;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Layout;
use PHPUnit\Framework\TestCase;
use Yireo\CspWhitelistInlineJs\Test\Integration\Stub\InlineScriptBlock;

/**
 * @magentoAppArea frontend
 * @magentoAppIsolation enabled
 */
class LayoutArgumentTest extends TestCase
{
    private const HTML = '<script>var a = 1;</script>';

    /**
     * @magentoConfigFixture csp_whitelist_inline_js/settings/mode custom
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode nonce
     * @magentoCache full_page disabled
     * @magentoCache layout disabled
     */
    public function testBooleanLayoutArgumentWhitelistsBlock()
    {
        $html = $this->renderBlock('csp.test.boolean', '<argument name="csp_whitelist" xsi:type="boolean">true</argument>');
        $this->assertMatchesRegularExpression('#^<script nonce="[^"]+">var a = 1;</script>$#', $html);
    }

    /**
     * @magentoConfigFixture csp_whitelist_inline_js/settings/mode custom
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode nonce
     * @magentoCache full_page disabled
     * @magentoCache layout disabled
     */
    public function testStringLayoutArgumentDoesNotWhitelistBlock()
    {
        $html = $this->renderBlock('csp.test.string', '<argument name="csp_whitelist" xsi:type="string">true</argument>');
        $this->assertSame(self::HTML, $html);
    }

    private function renderBlock(string $name, string $argument): string
    {
        $templateFile = dirname(__DIR__) . '/_files/inline-scripts.phtml';
        $xml = '<block class="' . InlineScriptBlock::class . '" name="' . $name . '">'
            . '<arguments>'
            . '<argument name="html" xsi:type="string">' . htmlspecialchars(self::HTML, ENT_XML1) . '</argument>'
            . '<argument name="template_file" xsi:type="string">' . htmlspecialchars($templateFile, ENT_XML1) . '</argument>'
            . $argument
            . '</arguments>'
            . '</block>';

        /** @var Layout $layout */
        $layout = ObjectManager::getInstance()->create(Layout::class);
        $layout->getUpdate()->addHandle('csp_whitelist_inline_js_test_' . str_replace('.', '_', $name));
        $layout->getUpdate()->addUpdate($xml);
        $layout->generateXml();
        $layout->generateElements();

        $block = $layout->getBlock($name);
        $this->assertInstanceOf(AbstractBlock::class, $block, 'Block from layout XML not found');

        return $block->toHtml();
    }
}
