<?php
declare(strict_types=1);

namespace App\Core;

// Zip access without requiring the php_zip extension. An .xlsx file is a
// zip of XML parts, and some XAMPP builds ship without ZipArchive
// ("Class ZipArchive not found" on the bulk upload page). When ZipArchive
// is present it is used; otherwise a pure-PHP reader handles stored and
// deflated entries (raw DEFLATE via gzinflate, which only needs zlib —
// compiled into PHP by default), and a pure-PHP writer builds stored
// (uncompressed) archives. If neither ZipArchive nor zlib is available,
// the caller gets a clear error telling the user to enable the zip
// extension in php.ini.
final class ZipFile
{
    private const MAX_ENTRIES = 10000;
    private const MAX_TOTAL_SIZE = 100 * 1024 * 1024;

    public static function hasZipArchive(): bool
    {
        return class_exists(\ZipArchive::class);
    }

    // name => contents for every file entry in the archive.
    public static function readAll(string $path): array
    {
        if (self::hasZipArchive()) {
            return self::readWithZipArchive($path);
        }
        return self::readFallback($path);
    }

    private static function readWithZipArchive(string $path): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Could not open the Excel file.');
        }
        try {
            $out = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($name === false || str_ends_with($name, '/')) {
                    continue;
                }
                $contents = $zip->getFromIndex($i);
                if ($contents !== false) {
                    $out[$name] = $contents;
                }
            }
            return $out;
        } finally {
            $zip->close();
        }
    }

    // Pure-PHP zip reader: End of Central Directory -> central directory
    // -> local file headers. Sizes come from the central directory, so
    // entries with a data descriptor (sizes zeroed in the local header)
    // still read correctly.
    public static function readFallback(string $path): array
    {
        $data = @file_get_contents($path);
        if ($data === false || $data === '') {
            throw new \RuntimeException('Could not open the Excel file.');
        }
        $eocd = self::findEocd($data);
        if ($eocd === null) {
            throw new \RuntimeException('Not a valid Excel file (not a zip archive).');
        }
        [$count, $cdSize, $cdOffset] = $eocd;
        if ($count > self::MAX_ENTRIES || $cdSize > strlen($data) || $cdOffset > strlen($data)) {
            throw new \RuntimeException('Could not read the Excel file.');
        }
        $out = [];
        $total = 0;
        $pos = $cdOffset;
        for ($i = 0; $i < $count; $i++) {
            if ($pos + 46 > strlen($data) || substr($data, $pos, 4) !== "PK\x01\x02") {
                break;
            }
            $h = unpack('vvermade/vverneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vfnlen/vexlen/vclen/vdisk/vintattr/Vextattr/Vlho', substr($data, $pos + 4, 42));
            if ($h === false) {
                break;
            }
            $name = substr($data, $pos + 46, $h['fnlen']);
            $pos += 46 + $h['fnlen'] + $h['exlen'] + $h['clen'];
            if ($name === '' || str_ends_with($name, '/')) {
                continue;
            }
            if ($h['method'] !== 0 && $h['method'] !== 8) {
                throw new \RuntimeException('Could not read the Excel file (unsupported compression).');
            }
            if ($h['usize'] > self::MAX_TOTAL_SIZE || $total + $h['usize'] > self::MAX_TOTAL_SIZE) {
                throw new \RuntimeException('Could not read the Excel file (file too large).');
            }
            $local = $h['lho'];
            if ($local + 30 > strlen($data) || substr($data, $local, 4) !== "PK\x03\x04") {
                throw new \RuntimeException('Could not read the Excel file.');
            }
            $lh = unpack('vfnlen/vexlen', substr($data, $local + 26, 4));
            if ($lh === false) {
                throw new \RuntimeException('Could not read the Excel file.');
            }
            $start = $local + 30 + $lh['fnlen'] + $lh['exlen'];
            $raw = substr($data, $start, $h['csize']);
            if ($raw === false || strlen($raw) !== $h['csize']) {
                throw new \RuntimeException('Could not read the Excel file.');
            }
            if ($h['method'] === 0) {
                $out[$name] = $raw;
            } else {
                if (!function_exists('gzinflate')) {
                    throw new \RuntimeException('This server has neither ZipArchive nor zlib — enable the zip extension in php.ini (extension=zip) and restart Apache.');
                }
                $inflated = @gzinflate($raw);
                if ($inflated === false) {
                    throw new \RuntimeException('Could not read the Excel file.');
                }
                $out[$name] = $inflated;
            }
            $total += $h['usize'];
        }
        return $out;
    }

    // Locate the End of Central Directory record: [entries, cd size, cd offset].
    // Returns null when the file is not a zip (or is ZIP64, which .xlsx
    // files never are at these sizes).
    private static function findEocd(string $data): ?array
    {
        $len = strlen($data);
        $tail = substr($data, max(0, $len - 65557));
        $pos = strrpos($tail, "PK\x05\x06");
        if ($pos === false) {
            return null;
        }
        $rec = substr($tail, $pos + 4, 18);
        if (strlen($rec) < 18) {
            return null;
        }
        $h = unpack('vdisk/vcddisk/ventries/vtotal/Vcdsize/Vcdoffset/vcommentlen', $rec);
        if ($h === false) {
            return null;
        }
        // ZIP64 markers mean the real values live elsewhere; bail out
        // rather than misreading them.
        if ($h['entries'] === 0xFFFF || $h['cdsize'] === 0xFFFFFFFF || $h['cdoffset'] === 0xFFFFFFFF) {
            return null;
        }
        return [(int) $h['total'], (int) $h['cdsize'], (int) $h['cdoffset']];
    }

    // Write name => contents to a zip file. Uses ZipArchive when available,
    // otherwise the pure-PHP writer below (stored entries, no compression).
    public static function write(string $path, array $files): bool
    {
        if (self::hasZipArchive()) {
            $zip = new \ZipArchive();
            if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
                return false;
            }
            foreach ($files as $name => $contents) {
                $zip->addFromString($name, $contents);
            }
            return $zip->close();
        }
        return file_put_contents($path, self::build($files)) !== false;
    }

    // Build a zip archive as bytes: local file headers + central directory
    // + End of Central Directory, all entries stored (method 0).
    public static function build(array $files): string
    {
        [$time, $date] = self::dosDateTime();
        $body = '';
        $central = '';
        $offset = 0;
        foreach ($files as $name => $contents) {
            $crc = crc32($contents);
            $size = strlen($contents);
            $body .= "PK\x03\x04"
                . pack('vvvvvVVVvv', 20, 0, 0, $time, $date, $crc, $size, $size, strlen($name), 0)
                . $name . $contents;
            $central .= "PK\x01\x02"
                . pack('vvvvvvVVVvvvvvVV', 20, 20, 0, 0, $time, $date, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $offset)
                . $name;
            $offset += 30 + strlen($name) + $size;
        }
        $eocd = "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($central), strlen($body), 0);
        return $body . $central . $eocd;
    }

    // Current time as DOS date/time fields.
    private static function dosDateTime(): array
    {
        $t = time();
        $h = (int) date('H', $t);
        $m = (int) date('i', $t);
        $s = (int) date('s', $t);
        $y = (int) date('Y', $t);
        $mo = (int) date('m', $t);
        $d = (int) date('d', $t);
        return [($h << 11) | ($m << 5) | (int) ($s / 2), (($y - 1980) << 9) | ($mo << 5) | $d];
    }
}
