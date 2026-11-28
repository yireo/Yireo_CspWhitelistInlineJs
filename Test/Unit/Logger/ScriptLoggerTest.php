<?php declare(strict_types=1);

namespace Yireo\CspWhitelistInlineJs\Test\Unit\Logger;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface as DirectoryWrite;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Filesystem\File\WriteInterface as FileWrite;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Yireo\CspWhitelistInlineJs\Logger\ScriptLogger;

class ScriptLoggerTest extends TestCase
{
    private const ROOT = '/var/www/magento';

    public function testDoesNotAddBlockWhenTemplateLookupFails(): void
    {
        $fileDriver = $this->createMock(FileDriver::class);
        $fileDriver->method('isFile')->willThrowException(new FileSystemException(new Phrase('error')));
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects($this->never())->method('getDirectoryWrite');

        $scriptLogger = new ScriptLogger($this->getDirectoryList(), $filesystem, $fileDriver);
        $this->assertFalse($scriptLogger->add($this->getBlock(self::ROOT . '/app/foo.phtml')));
        $scriptLogger->log();
    }

    public function testKeepsAbsolutePathOfTemplateOutsideOfMagentoRoot(): void
    {
        $directoryWrite = $this->getDirectoryWrite($this->getLock());
        $directoryWrite->expects($this->once())
            ->method('writeFile')
            ->with(ScriptLogger::LOG_FILE, "/opt/templates/foo.phtml\napp/design/bar.phtml\n", 'w');

        $scriptLogger = $this->getScriptLogger($directoryWrite);
        $scriptLogger->add($this->getBlock(self::ROOT . '/app/design/bar.phtml'));
        $scriptLogger->add($this->getBlock('/opt/templates/foo.phtml'));
        $scriptLogger->log();
    }

    public function testDoesNotMatchRootAsPrefixOfSiblingFolder(): void
    {
        $directoryWrite = $this->getDirectoryWrite($this->getLock());
        $directoryWrite->expects($this->once())
            ->method('writeFile')
            ->with(ScriptLogger::LOG_FILE, self::ROOT . "-old/foo.phtml\n", 'w');

        $scriptLogger = $this->getScriptLogger($directoryWrite);
        $scriptLogger->add($this->getBlock(self::ROOT . '-old/foo.phtml'));
        $scriptLogger->log();
    }

    public function testRemovesEmptyLinesAndPaddingFromExistingLog(): void
    {
        $directoryWrite = $this->getDirectoryWrite($this->getLock());
        $directoryWrite->method('isExist')->willReturn(true);
        $directoryWrite->method('readFile')->willReturn("\x00\nb.phtml\n\n\na.phtml\n \t");
        $directoryWrite->expects($this->once())
            ->method('writeFile')
            ->with(ScriptLogger::LOG_FILE, "a.phtml\nb.phtml\nc.phtml\n", 'w');

        $scriptLogger = $this->getScriptLogger($directoryWrite);
        $scriptLogger->add($this->getBlock(self::ROOT . '/c.phtml'));
        $scriptLogger->log();
    }

    public function testIgnoresFailingLogDirectoryAndClearsBuffer(): void
    {
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects($this->once())
            ->method('getDirectoryWrite')
            ->with(DirectoryList::LOG)
            ->willThrowException(new FileSystemException(new Phrase('error')));

        $scriptLogger = new ScriptLogger($this->getDirectoryList(), $filesystem, $this->getFileDriver());
        $scriptLogger->add($this->getBlock(self::ROOT . '/foo.phtml'));
        $scriptLogger->log();
        $scriptLogger->log();
    }

    public function testIgnoresFailingLockFile(): void
    {
        $directoryWrite = $this->createMock(DirectoryWrite::class);
        $directoryWrite->method('openFile')->willThrowException(new FileSystemException(new Phrase('error')));
        $directoryWrite->expects($this->never())->method('writeFile');

        $scriptLogger = $this->getScriptLogger($directoryWrite);
        $scriptLogger->add($this->getBlock(self::ROOT . '/foo.phtml'));
        $scriptLogger->log();
    }

    public function testReleasesLockWhenWritingFails(): void
    {
        $lock = $this->getLock();
        $lock->expects($this->once())->method('lock');
        $lock->expects($this->once())->method('unlock');
        $lock->expects($this->once())->method('close');

        $directoryWrite = $this->getDirectoryWrite($lock);
        $directoryWrite->method('writeFile')->willThrowException(new FileSystemException(new Phrase('error')));

        $scriptLogger = $this->getScriptLogger($directoryWrite);
        $scriptLogger->add($this->getBlock(self::ROOT . '/foo.phtml'));
        $scriptLogger->log();
    }

    public function testReleasesLockOnUnexpectedError(): void
    {
        $lock = $this->getLock();
        $lock->expects($this->once())->method('unlock');
        $lock->expects($this->once())->method('close');

        $directoryWrite = $this->getDirectoryWrite($lock);
        $directoryWrite->method('isExist')->willThrowException(new RuntimeException('error'));

        $scriptLogger = $this->getScriptLogger($directoryWrite);
        $scriptLogger->add($this->getBlock(self::ROOT . '/foo.phtml'));

        $this->expectException(RuntimeException::class);
        $scriptLogger->log();
    }

    private function getScriptLogger(DirectoryWrite $directoryWrite): ScriptLogger
    {
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->with(DirectoryList::LOG)->willReturn($directoryWrite);

        return new ScriptLogger($this->getDirectoryList(), $filesystem, $this->getFileDriver());
    }

    private function getDirectoryWrite(FileWrite $lock): DirectoryWrite&MockObject
    {
        $directoryWrite = $this->createMock(DirectoryWrite::class);
        $directoryWrite->method('openFile')->with(ScriptLogger::LOG_FILE . '.lock', 'w')->willReturn($lock);

        return $directoryWrite;
    }

    private function getLock(): FileWrite&MockObject
    {
        return $this->createMock(FileWrite::class);
    }

    private function getDirectoryList(): DirectoryList
    {
        $directoryList = $this->createMock(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn(self::ROOT . '/');

        return $directoryList;
    }

    private function getFileDriver(): FileDriver
    {
        $fileDriver = $this->createMock(FileDriver::class);
        $fileDriver->method('isFile')->willReturn(true);

        return $fileDriver;
    }

    private function getBlock(string $templateFile): Template
    {
        $block = $this->createMock(Template::class);
        $block->method('getTemplateFile')->willReturn($templateFile);

        return $block;
    }
}
