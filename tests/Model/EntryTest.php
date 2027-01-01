<?php

declare(strict_types=1);

namespace Archive7z\Tests\Model;

use Archive7z\Archive7z;
use Archive7z\Model\Entry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EntryTest extends TestCase
{
    private string $fixturesDir;

    protected function setUp(): void
    {
        $this->fixturesDir = \dirname(__DIR__).'/fixtures';
    }

    /**
     * @see https://github.com/Gemorroj/Archive7z/issues/5
     */
    public function testPackedSize(): void
    {
        $expectedResults = [
            '0', // directory
            '165102', // solid archive
            '',
            '',
            '',
        ];
        $actualResults = [];

        $archive = new Archive7z($this->fixturesDir.'/7z/windows/7zip-18.05/sample.7z');
        foreach ($archive->getEntries() as $entry) {
            $actualResults[] = $entry->getPackedSize();
        }

        self::assertEquals($expectedResults, $actualResults);
    }

    public function testExtract(): void
    {
        $archive = new Archive7z('fake.7z');
        $entry = new Entry($archive, [
            'Path' => 'some-path',
        ]);

        $this->expectException(\Exception::class);
        $entry->extract(\sys_get_temp_dir());
    }

    /**
     * @see https://github.com/Gemorroj/Archive7z/pull/24
     */
    public function testDirectory(): void
    {
        $archive = new Archive7z($this->fixturesDir.'/tar/windows/7zip-18.05/sample.tar');

        $folder = $archive->getEntry('test');
        \assert($folder instanceof Entry);
        $property = new \ReflectionProperty(Entry::class, 'folder');

        self::assertSame('+', $property->getValue($folder));
    }

    /**
     * @return list<list<string>>
     */
    public static function featureProvider(): array
    {
        return [
            ['7z/windows/7zip-26.04/features.7z'],
            ['zip/windows/7zip-26.04/features.zip'],
            ['tar/linux/gnutar-1.34/features.tar'],
            ['tar/linux/bsdtar-3.6.2/features.tar'],
            ['zip/linux/bsdtar-3.6.2/features.zip'],
        ];
    }

    #[DataProvider('featureProvider')]
    public function testContentFeatures(string $archiveName): void
    {
        $archive = new Archive7z($this->fixturesDir.'/'.$archiveName);

        $entries = [];
        foreach ($archive->getEntries() as $entry) {
            $entries[(string) $entry->getUnixPath()] = $entry;
        }

        self::assertArrayHasKey('name with spaces.txt', $entries);
        self::assertArrayHasKey('noextension', $entries);
        self::assertArrayHasKey('UPPER.TXT', $entries);
        self::assertArrayHasKey('zero.txt', $entries);
        self::assertSame('0', $entries['zero.txt']->getSize());
        self::assertArrayHasKey('nested/one/two/deep.txt', $entries);

        self::assertTrue($entries['empty']->isDirectory());
        self::assertTrue($entries['nested/one']->isDirectory());

        $longNames = [];
        foreach (\array_keys($entries) as $path) {
            if (\str_starts_with($path, 'long-')) {
                $longNames[] = $path;
            }
        }
        self::assertCount(1, $longNames);
        self::assertGreaterThan(100, \strlen((string) \current($longNames)));
    }

    public function testLinkAndMode(): void
    {
        $archive = new Archive7z('fake.7z');

        $symbolicLink = new Entry($archive, [
            'Path' => 'link.txt',
            'Mode' => 'lrwxrwxrwx',
            'Symbolic Link' => '../../etc/passwd',
            'Hard Link' => '',
        ]);
        self::assertTrue($symbolicLink->isSymbolicLink());
        self::assertFalse($symbolicLink->isHardLink());
        self::assertFalse($symbolicLink->isDirectory());
        self::assertSame('lrwxrwxrwx', $symbolicLink->getMode());
        self::assertSame('lrwxrwxrwx', $symbolicLink->getUnixMode());
        self::assertSame('../../etc/passwd', $symbolicLink->getSymbolicLink());
        self::assertSame('', $symbolicLink->getHardLink());

        $modeOnlyLink = new Entry($archive, [
            'Path' => 'zip-link-mode',
            'Mode' => 'lrwxrwxrwx',
        ]);
        self::assertTrue($modeOnlyLink->isSymbolicLink());
        self::assertNull($modeOnlyLink->getSymbolicLink());

        $hardLink = new Entry($archive, [
            'Path' => 'hard.txt',
            'Mode' => '-rw-r--r--',
            'Symbolic Link' => '',
            'Hard Link' => 'target.txt',
        ]);
        self::assertTrue($hardLink->isHardLink());
        self::assertFalse($hardLink->isSymbolicLink());
        self::assertSame('-rw-r--r--', $hardLink->getUnixMode());
        self::assertSame('target.txt', $hardLink->getHardLink());

        $zipLink = new Entry($archive, [
            'Path' => 'zip-link',
            'Attributes' => 'A lrwxrwxrwx',
        ]);
        self::assertTrue($zipLink->isSymbolicLink());
        self::assertFalse($zipLink->isHardLink());
        self::assertSame('lrwxrwxrwx', $zipLink->getUnixMode());

        $regular = new Entry($archive, [
            'Path' => 'file.txt',
            'Attributes' => 'A -rw-r--r--',
        ]);
        self::assertFalse($regular->isSymbolicLink());
        self::assertFalse($regular->isHardLink());
        self::assertSame('-rw-r--r--', $regular->getUnixMode());

        $directory = new Entry($archive, [
            'Path' => 'dir',
            'Mode' => 'drwxr-xr-x',
        ]);
        self::assertTrue($directory->isDirectory());
        self::assertFalse($directory->isSymbolicLink());
        self::assertFalse($directory->isHardLink());

        $unixDirectory = new Entry($archive, [
            'Path' => 'unix-dir',
            'Attributes' => 'A drwxr-xr-x',
        ]);
        self::assertTrue($unixDirectory->isDirectory());
        self::assertSame('drwxr-xr-x', $unixDirectory->getUnixMode());

        $device = new Entry($archive, [
            'Path' => 'null',
            'Mode' => 'crw-rw-rw-',
        ]);
        self::assertSame('crw-rw-rw-', $device->getUnixMode());

        $fallbackMode = new Entry($archive, [
            'Path' => 'fallback.txt',
            'Mode' => 'invalid',
            'Attributes' => 'A -rw-r--r--',
        ]);
        self::assertSame('-rw-r--r--', $fallbackMode->getUnixMode());

        $noMode = new Entry($archive, [
            'Path' => 'plain.txt',
            'Attributes' => 'A',
        ]);
        self::assertNull($noMode->getUnixMode());
        self::assertFalse($noMode->isDirectory());
        self::assertFalse($noMode->isSymbolicLink());

        $whitespaceLinks = new Entry($archive, [
            'Path' => 'whitespace.txt',
            'Symbolic Link' => '   ',
            'Hard Link' => "\t",
        ]);
        self::assertFalse($whitespaceLinks->isSymbolicLink());
        self::assertFalse($whitespaceLinks->isHardLink());
    }

    public function testLinksFromTarArchive(): void
    {
        $archive = new Archive7z($this->fixturesDir.'/tar/linux/gnutar-1.34/links.tar');
        $entries = $this->entriesByUnixPath($archive);

        self::assertFalse($entries['target.txt']->isSymbolicLink());
        self::assertFalse($entries['target.txt']->isHardLink());
        self::assertSame('-rw-r--r--', $entries['target.txt']->getUnixMode());

        self::assertTrue($entries['sym.txt']->isSymbolicLink());
        self::assertFalse($entries['sym.txt']->isHardLink());
        self::assertSame('lrwxrwxrwx', $entries['sym.txt']->getUnixMode());
        self::assertSame('target.txt', $entries['sym.txt']->getSymbolicLink());

        self::assertTrue($entries['hard.txt']->isHardLink());
        self::assertFalse($entries['hard.txt']->isSymbolicLink());
        self::assertSame('target.txt', $entries['hard.txt']->getHardLink());

        self::assertTrue($entries['dir']->isDirectory());
        self::assertSame('drwxr-xr-x', $entries['dir']->getUnixMode());
    }

    public function testSymlinkFromZipArchive(): void
    {
        $archive = new Archive7z($this->fixturesDir.'/zip/linux/bsdtar-3.6.2/links.zip');
        $entries = $this->entriesByUnixPath($archive);

        self::assertFalse($entries['target.txt']->isSymbolicLink());
        self::assertFalse($entries['target.txt']->isHardLink());
        self::assertSame('-rw-r--r--', $entries['target.txt']->getUnixMode());

        self::assertTrue($entries['sym.txt']->isSymbolicLink());
        self::assertFalse($entries['sym.txt']->isHardLink());
        self::assertSame('lrwxrwxrwx', $entries['sym.txt']->getUnixMode());
        self::assertNull($entries['sym.txt']->getSymbolicLink());
    }

    public function testData(): void
    {
        $expectedResultsFirst = [
            'Path = test',
            'Size = 0',
            'Packed Size = 0',
            // 'Modified = 2018-10-14 15:41:42.5198371',
            'Modified = fake',
            'Attributes = D',
            'CRC = ',
            'Encrypted = -',
            'Method = ',
            'Block = ',
        ];
        $expectedResultsSecond = [
            'Path = 1.jpg',
            'Size = 91216',
            'Packed Size = 165102',
            // 'Modified = 2013-06-10 09:56:07.0000000',
            'Modified = fake',
            'Attributes = A',
            'CRC = 871345C2',
            'Encrypted = -',
            'Method = LZMA2:192k',
            'Block = 0',
        ];

        $archive = new Archive7z($this->fixturesDir.'/7z/windows/7zip-18.05/sample.7z');
        [$firstEntry, $secondEntry] = $archive->getEntries();

        $actualResultFirst = $firstEntry->getData();
        $actualResultSecond = $secondEntry->getData();
        $actualResultFirst[3] = 'Modified = fake';
        $actualResultSecond[3] = 'Modified = fake';

        self::assertSame($expectedResultsFirst, $actualResultFirst);
        self::assertSame($expectedResultsSecond, $actualResultSecond);
    }

    /**
     * @return array<string, Entry>
     */
    private function entriesByUnixPath(Archive7z $archive): array
    {
        $entries = [];
        foreach ($archive->getEntries() as $entry) {
            $entries[(string) $entry->getUnixPath()] = $entry;
        }

        return $entries;
    }
}
