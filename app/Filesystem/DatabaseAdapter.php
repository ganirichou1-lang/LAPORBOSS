<?php

namespace App\Filesystem;

use Illuminate\Database\ConnectionInterface;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToMoveFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToSetVisibility;

/**
 * Menyimpan berkas di tabel database (isi dalam base64).
 * Dipakai di hosting serverless (Vercel) yang tidak punya disk permanen,
 * sehingga lampiran tersimpan aman bersama data lain di Postgres.
 */
class DatabaseAdapter implements FilesystemAdapter
{
    public function __construct(
        private ConnectionInterface $db,
        private string $table = 'tb_berkas',
    ) {}

    private function query()
    {
        return $this->db->table($this->table);
    }

    private function row(string $path): ?object
    {
        return $this->query()->where('path', $path)->first();
    }

    public function fileExists(string $path): bool
    {
        return $this->query()->where('path', $path)->exists();
    }

    public function directoryExists(string $path): bool
    {
        $prefix = rtrim($path, '/').'/';

        return $this->query()->where('path', 'like', $prefix.'%')->exists();
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $now = now();
        $this->query()->upsert([[
            'path' => $path,
            'isi' => base64_encode($contents),
            'mime' => $config->get('mimetype') ?? (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: 'application/octet-stream',
            'ukuran' => strlen($contents),
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['path'], ['isi', 'mime', 'ukuran', 'updated_at']);
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->write($path, (string) stream_get_contents($contents), $config);
    }

    public function read(string $path): string
    {
        $row = $this->row($path);

        if (! $row) {
            throw UnableToReadFile::fromLocation($path, 'Berkas tidak ditemukan.');
        }

        return (string) base64_decode($row->isi);
    }

    public function readStream(string $path)
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $this->read($path));
        rewind($stream);

        return $stream;
    }

    public function delete(string $path): void
    {
        $this->query()->where('path', $path)->delete();
    }

    public function deleteDirectory(string $path): void
    {
        $this->query()->where('path', 'like', rtrim($path, '/').'/%')->delete();
    }

    public function createDirectory(string $path, Config $config): void
    {
        // Direktori bersifat virtual; tidak perlu dibuat.
    }

    public function setVisibility(string $path, string $visibility): void
    {
        throw UnableToSetVisibility::atLocation($path, 'Tidak didukung.');
    }

    public function visibility(string $path): FileAttributes
    {
        return new FileAttributes($path, null, 'private');
    }

    public function mimeType(string $path): FileAttributes
    {
        return new FileAttributes($path, null, null, null, $this->meta($path)->mime);
    }

    public function lastModified(string $path): FileAttributes
    {
        return new FileAttributes($path, null, null, strtotime((string) $this->meta($path)->updated_at));
    }

    public function fileSize(string $path): FileAttributes
    {
        return new FileAttributes($path, (int) $this->meta($path)->ukuran);
    }

    private function meta(string $path): object
    {
        $row = $this->query()->select('mime', 'ukuran', 'updated_at')->where('path', $path)->first();

        if (! $row) {
            throw UnableToRetrieveMetadata::create($path, 'metadata', 'Berkas tidak ditemukan.');
        }

        return $row;
    }

    public function listContents(string $path, bool $deep): iterable
    {
        $prefix = $path === '' ? '' : rtrim($path, '/').'/';
        $rows = $this->query()->select('path', 'ukuran', 'updated_at')
            ->where('path', 'like', $prefix.'%')->orderBy('path')->get();
        $dirs = [];

        foreach ($rows as $row) {
            $relative = substr($row->path, strlen($prefix));

            if (! $deep && str_contains($relative, '/')) {
                $dir = $prefix.strstr($relative, '/', true);
                if (! isset($dirs[$dir])) {
                    $dirs[$dir] = true;
                    yield new DirectoryAttributes($dir);
                }

                continue;
            }

            yield new FileAttributes($row->path, (int) $row->ukuran, null, strtotime((string) $row->updated_at));
        }
    }

    public function move(string $source, string $destination, Config $config): void
    {
        if (! $this->fileExists($source)) {
            throw UnableToMoveFile::fromLocationTo($source, $destination);
        }

        $this->db->transaction(function () use ($source, $destination): void {
            $this->query()->where('path', $destination)->delete();
            $this->query()->where('path', $source)->update(['path' => $destination, 'updated_at' => now()]);
        });
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        if (! $this->fileExists($source)) {
            throw UnableToCopyFile::fromLocationTo($source, $destination);
        }

        $this->write($destination, $this->read($source), $config);
    }
}
