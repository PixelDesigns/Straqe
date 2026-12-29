<?php

declare(strict_types=1);

namespace App\Documents\Files;

use DateTimeInterface;

/**
 * A ZIP written while it is sent: no second copy on the disk, no memory. The
 * files go in as they are (documents are packed already), and their size and
 * checksum are known, so the length of the whole is too. Under 4 GB.
 */
final class ZipStream
{
    /** @var list<array{name: string, path: string, size: int, crc: int, time: int}> */
    private array $files = [];

    /** @var array<string, true> */
    private array $names = [];

    public function add(string $path, string $name, int $size, int $crc, DateTimeInterface $changed): void
    {
        $this->files[] = ['name' => $this->free($name), 'path' => $path, 'size' => $size, 'crc' => $crc, 'time' => self::time($changed)];
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_column($this->files, 'name');
    }

    public function length(): int
    {
        // 30 + 46 bytes of headers for each file, 22 at the end.
        return array_sum(array_map(fn (array $file): int => 76 + 2 * strlen($file['name']) + $file['size'], $this->files)) + 22;
    }

    /** @param resource $out */
    public function send($out): void
    {
        $directory = '';
        $offset = 0;

        foreach ($this->files as $file) {
            // Version 2.0, names in UTF-8, stored.
            $facts = pack('vvvVVVVvv', 20, 0x0800, 0, $file['time'], $file['crc'], $file['size'], $file['size'], strlen($file['name']), 0);
            fwrite($out, "PK\x03\x04".$facts.$file['name']);
            $in = fopen($file['path'], 'rb');

            if ($in !== false) {
                stream_copy_to_stream($in, $out, $file['size']);
                fclose($in);
            }

            $directory .= "PK\x01\x02".pack('v', 20).$facts.pack('vvvVV', 0, 0, 0, 0, $offset).$file['name'];
            $offset += 30 + strlen($file['name']) + $file['size'];
        }

        fwrite($out, $directory."PK\x05\x06".pack('vvvvVVv', 0, 0, count($this->files), count($this->files), strlen($directory), $offset, 0));
    }

    /** Two documents can have files of the same name: "leiras (2).pdf". */
    private function free(string $name): string
    {
        $name = ltrim(str_replace(['/', '\\'], '-', $name), '.');
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $extension = pathinfo($name, PATHINFO_EXTENSION);

        for ($free = $name, $number = 2; isset($this->names[mb_strtolower($free)]); $number++) {
            $free = "{$stem} ({$number}).{$extension}";
        }

        $this->names[mb_strtolower($free)] = true;

        return $free;
    }

    /** The two words of MS-DOS: the time, then the date. */
    private static function time(DateTimeInterface $changed): int
    {
        [$year, $month, $day, $hour, $minute, $second] = array_map(intval(...), explode(' ', $changed->format('Y n j G i s')));

        return (max(0, $year - 1980) << 25) | ($month << 21) | ($day << 16) | ($hour << 11) | ($minute << 5) | intdiv($second, 2);
    }
}
