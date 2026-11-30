<?php declare(strict_types=1);

namespace Yireo\CspWhitelistInlineJs\Test\Integration\Controller;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\TestCase\AbstractController;
use Yireo\CspWhitelistInlineJs\Test\Integration\Stub\InlineScriptBlock;

/**
 * @magentoAppArea frontend
 * @magentoAppIsolation enabled
 */
class HomepageTest extends AbstractController
{
    private const LOG_FILE = 'yireo-csp-whitelist-inline-js.log';
    private const SCRIPT = '<script>var a = 1;</script>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->getLogDirectory()->delete(self::LOG_FILE);
    }

    protected function tearDown(): void
    {
        $this->getLogDirectory()->delete(self::LOG_FILE);
        $this->getLogDirectory()->delete(self::LOG_FILE . '.lock');
        parent::tearDown();
    }

    /**
     * @magentoConfigFixture csp_whitelist_inline_js/settings/mode all
     * @magentoConfigFixture current_store csp_whitelist_inline_js/settings/logging 1
     * @magentoConfigFixture current_store csp_utilities/settings/inline_script_mode nonce
     * @magentoCache full_page disabled
     * @magentoCache layout disabled
     */
    public function testRendersHomepageWithRelativeLogPathsWhenLoggingIsEnabled()
    {
        $this->addInlineScriptBlock();
        $this->dispatch('/');
        $response = $this->assertResponseIsOk();
        $this->assertMatchesRegularExpression('#<script nonce="[^"]+">var a = 1;</script>#', (string)$response->getBody());
        $this->sendResponse();

        $logDirectory = $this->getLogDirectory();
        $this->assertTrue($logDirectory->isExist(self::LOG_FILE), 'No templates were logged for the homepage');

        $lines = explode("\n", trim($logDirectory->readFile(self::LOG_FILE), " \f\n\r\t\v\x00"));
        $this->assertContains($this->getRelativeTemplateFile(), $lines);

        $root = $this->_objectManager->get(DirectoryList::class)->getRoot();
        foreach ($lines as $line) {
            $this->assertStringStartsNotWith($root . '/', $line);
        }
    }

    /**
     * @magentoConfigFixture csp_whitelist_inline_js/settings/mode all
     * @magentoConfigFixture current_store csp_whitelist_inline_js/settings/logging 0
     * @magentoCache full_page disabled
     * @magentoCache layout disabled
     */
    public function testWritesNoLogWhenLoggingIsDisabled()
    {
        $this->addInlineScriptBlock();
        $this->dispatch('/');
        $this->assertResponseIsOk();
        $this->sendResponse();

        $this->assertFalse($this->getLogDirectory()->isExist(self::LOG_FILE));
    }

    private function addInlineScriptBlock(): void
    {
        $xml = '<referenceContainer name="before.body.end">'
            . '<block class="' . InlineScriptBlock::class . '" name="csp.test.homepage">'
            . '<arguments>'
            . '<argument name="html" xsi:type="string">' . htmlspecialchars(self::SCRIPT, ENT_XML1) . '</argument>'
            . '<argument name="template_file" xsi:type="string">'
            . htmlspecialchars($this->getTemplateFile(), ENT_XML1)
            . '</argument>'
            . '</arguments>'
            . '</block>'
            . '</referenceContainer>';

        $this->_objectManager->get(LayoutInterface::class)->getUpdate()->addUpdate($xml);
    }

    private function sendResponse(): void
    {
        $this->_objectManager->get(EventManager::class)->dispatch(
            'controller_front_send_response_before',
            ['request' => $this->getRequest(), 'response' => $this->getResponse()]
        );
    }

    private function assertResponseIsOk(): HttpResponse
    {
        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);
        $this->assertSame(200, $response->getHttpResponseCode());

        return $response;
    }

    private function getTemplateFile(): string
    {
        return dirname(__DIR__) . '/_files/inline-scripts.phtml';
    }

    private function getRelativeTemplateFile(): string
    {
        $root = rtrim($this->_objectManager->get(DirectoryList::class)->getRoot(), '/') . '/';
        $templateFile = $this->getTemplateFile();

        return str_starts_with($templateFile, $root) ? substr($templateFile, strlen($root)) : $templateFile;
    }

    private function getLogDirectory(): WriteInterface
    {
        return $this->_objectManager->get(Filesystem::class)->getDirectoryWrite(DirectoryList::LOG);
    }
}
