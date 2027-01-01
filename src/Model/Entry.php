<?php

declare(strict_types=1);

namespace Archive7z\Model;

use Archive7z\Archive7z;
use Archive7z\Exception\ProcessFailedException;
use Archive7z\Exception\RuntimeException;

/*
7-Zip: 7z
Path = test\test.txt
Size = 14
Packed Size =
Modified = 2013-10-23 16:28:51
Attributes = A -rw-r--r--
CRC = A346C3A7
Encrypted = -
Method = LZMA2:192k
Block = 0

7-Zip: tar
Path = test\test.txt
Folder = -
Size = 14
Packed Size = 512
Modified = 2013-10-23 16:28:51
Mode = -rwxrwxrwx
User =
Group =
Symbolic Link =
Hard Link =
Characteristics = ASCII

7-Zip: zip
Path = test\test.txt
Folder = -
Size = 14
Packed Size = 14
Modified = 2013-10-23 16:28:51
Created = 2018-10-14 15:57:19
Accessed = 2018-10-14 15:58:59
Attributes =  -rw-r--r--
Encrypted = -
Comment =
CRC = A346C3A7
Method = Store
Characteristics = NTFS
Host OS = Unix
Version = 10
Volume Index = 0
Offset = 146577

7-Zip: iso
Path = folder/subdoc
Folder = -
Size = 6
Packed Size = 6
Modified = 2018-06-17 19:22:27

7-Zip: xz
Size = 3
Packed Size = 60
Method = LZMA2:23 CRC64
 */
class Entry
{
    private const UNIX_MODE_PATTERN = '[-bcdlps][rwxstST-]{9}';

    /**
     * Raw data.
     *
     * @var list<string>
     */
    private array $data = [];
    private ?string $path = null;

    private ?string $size = null;

    private ?string $packedSize = null;

    private ?string $modified = null;

    private ?string $created = null;

    private ?string $attributes = null;

    private ?string $crc = null;

    private ?string $encrypted = null;

    private ?string $method = null;

    private ?string $block = null;

    private ?string $comment = null;
    /**
     * Unix|Win32|FAT|NTFS|Windows|Mac OS.
     */
    private ?string $hostOs = null;

    private ?string $characteristics = null;

    private ?string $folder = null;

    private ?string $mode = null;

    private ?string $symbolicLink = null;

    private ?string $hardLink = null;

    /**
     * Live reference to the mutable archive instance.
     *
     * Changes to the archive (password, output directory, etc.) made
     * after fetching entries affect this entry as well.
     */
    private Archive7z $archive;

    /**
     * @param array<string, string|list<string>> $data
     */
    public function __construct(Archive7z $archive, array $data)
    {
        $this->archive = $archive;
        $this->parseData($data);
    }

    /**
     * @param array<string, string|list<string>> $data
     */
    private function parseData(array $data): void
    {
        foreach ($data as $key => $value) {
            if ('' === $key) {
                if (\is_array($value)) {
                    $this->data = $value;
                }
                continue;
            }

            if (!\is_string($value)) {
                continue;
            }

            switch ($key) {
                case 'Path':
                    $this->path = $value;
                    break;

                case 'Folder':
                    $this->folder = $value;
                    break;

                case 'Mode':
                    $this->mode = $value;
                    break;

                case 'Symbolic Link':
                    $this->symbolicLink = $value;
                    break;

                case 'Hard Link':
                    $this->hardLink = $value;
                    break;

                case 'Size':
                    $this->size = $value;
                    break;

                case 'Packed Size':
                    $this->packedSize = $value;
                    break;

                case 'Modified':
                    $this->modified = $value;
                    break;

                case 'Created':
                    $this->created = $value;
                    break;

                case 'Attributes':
                    $this->attributes = $value;
                    break;

                case 'Encrypted':
                    $this->encrypted = $value;
                    break;

                case 'Comment':
                    $this->comment = $value;
                    break;

                case 'CRC':
                    $this->crc = $value;
                    break;

                case 'Method':
                    $this->method = $value;
                    break;

                case 'Block':
                    $this->block = $value;
                    break;

                case 'Host OS':
                    $this->hostOs = $value;
                    break;

                case 'Characteristics':
                    $this->characteristics = $value;
                    break;
            }
        }
    }

    /**
     * @return list<string> raw data
     */
    public function getData(): array
    {
        return $this->data;
    }

    public function isDirectory(): bool
    {
        return '+' === $this->folder
            || \str_contains((string) $this->attributes, 'D')
            || \str_starts_with($this->getUnixMode() ?? '', 'd');
    }

    public function isEncrypted(): bool
    {
        return '+' === $this->encrypted;
    }

    /**
     * Detected by the "Symbolic Link" field or the "l" file type in the Unix mode.
     *
     * The link target is not exposed by every archive format. For example,
     * 7-Zip stores the target of a ZIP symlink as the entry content, so
     * getSymbolicLink() can return null even when this method returns true.
     */
    public function isSymbolicLink(): bool
    {
        return (null !== $this->symbolicLink && '' !== \trim($this->symbolicLink))
            || \str_starts_with($this->getUnixMode() ?? '', 'l');
    }

    public function isHardLink(): bool
    {
        return null !== $this->hardLink && '' !== \trim($this->hardLink);
    }

    /**
     * @throws RuntimeException
     * @throws ProcessFailedException
     */
    public function getContent(): string
    {
        if (null === $this->path) {
            throw new RuntimeException('Entry path is not available');
        }

        return $this->archive->getContent($this->path);
    }

    /**
     * @param string|null $directory target directory (current directory by default)
     *
     * @throws RuntimeException
     * @throws ProcessFailedException
     */
    public function extract(?string $directory = null): void
    {
        if (null === $this->path) {
            throw new RuntimeException('Entry path is not available');
        }

        $this->archive->extractEntry($this->path, $directory);
    }

    public function getAttributes(): ?string
    {
        return $this->attributes;
    }

    public function getBlock(): ?string
    {
        return $this->block;
    }

    public function getCrc(): ?string
    {
        return $this->crc;
    }

    public function getMethod(): ?string
    {
        return $this->method;
    }

    public function getModified(): ?string
    {
        return $this->modified;
    }

    public function getCreated(): ?string
    {
        return $this->created;
    }

    /**
     * return size only for first file of solid block.
     *
     * @see https://github.com/Gemorroj/Archive7z/issues/5
     */
    public function getPackedSize(): ?string
    {
        return $this->packedSize;
    }

    public function getPath(): ?string
    {
        return $this->path;
    }

    public function getUnixPath(): ?string
    {
        $path = $this->getPath();
        if (null === $path) {
            return null;
        }

        return \str_replace('\\', '/', $path);
    }

    public function getSize(): ?string
    {
        return $this->size;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function getHostOs(): ?string
    {
        return $this->hostOs;
    }

    public function getCharacteristics(): ?string
    {
        return $this->characteristics;
    }

    /**
     * Raw "Mode" field as reported by 7-Zip, may be empty or null.
     * Use getUnixMode() for a validated Unix mode.
     */
    public function getMode(): ?string
    {
        return $this->mode;
    }

    public function getSymbolicLink(): ?string
    {
        return $this->symbolicLink;
    }

    public function getHardLink(): ?string
    {
        return $this->hardLink;
    }

    /**
     * 10-character Unix mode like "-rw-r--r--" or "lrwxrwxrwx".
     * Taken from the "Mode" field or the Unix part of "Attributes".
     */
    public function getUnixMode(): ?string
    {
        $mode = null !== $this->mode ? \trim($this->mode) : '';

        if (1 === \preg_match('/^'.self::UNIX_MODE_PATTERN.'$/', $mode)) {
            return $mode;
        }

        $attributes = null !== $this->attributes ? \trim($this->attributes) : '';

        if (1 === \preg_match('/(?:^|\s)('.self::UNIX_MODE_PATTERN.')(?:\s|$)/', $attributes, $matches)) {
            return $matches[1];
        }

        return null;
    }
}
