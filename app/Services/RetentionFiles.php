<?php

namespace App\Services;

use App\Models\Application;
use App\Models\CandidateFile;
use FilesystemIterator;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class RetentionFiles
{
    /** Include interrupted uploads in the application's exact private folders. */
    public function applicationPaths(Application $application): array
    {
        $paths = [];
        foreach ($this->prefixes($application) as $prefix) {
            $folder = $this->safe(rtrim($prefix, '/'));
            if (! file_exists($folder)) {
                continue;
            }
            if (! is_dir($folder)) {
                throw new RuntimeException('unsafe_path');
            }
            foreach (new FilesystemIterator($folder, FilesystemIterator::SKIP_DOTS) as $item) {
                if (count($paths) >= 1000 || ! preg_match('/\A[a-f0-9-]{36}\.(?:pdf|docx|jpg|png)\z/D', $item->getFilename())) {
                    throw new RuntimeException('unsafe_path');
                }
                $relative = $prefix.$item->getFilename();
                $paths[$relative] = $this->safe($relative);
            }
        }

        return $paths;
    }

    public function prefixes(Application $application): array
    {
        $scope = $application->company_id.'/'.$application->job_id.'/'.$application->id.'/';

        return ['cv/'.$scope, 'portfolio/'.$scope];
    }

    /** @return array<string, string> relative => canonical absolute path */
    public function paths(Application $application, CandidateFile $file): array
    {
        $scope = $application->company_id.'/'.$application->job_id.'/'.$application->id;
        if (! preg_match('~\A(?:cv|portfolio)/'.preg_quote($scope, '~').'/[a-f0-9-]{36}\.(?:pdf|docx|jpg|png)\z~D', $file->path)) {
            throw new RuntimeException('unsafe_path');
        }
        $paths = [$file->path];
        if ($file->preview_path && $file->preview_path !== $file->path) {
            if (! preg_match('~\Apreviews/'.$file->id.'/[a-f0-9]{64}\.pdf\z~D', $file->preview_path)) {
                throw new RuntimeException('unsafe_path');
            }
            $paths[] = $file->preview_path;
        }
        $folder = $this->safe('previews/'.$file->id);
        if (is_dir($folder)) {
            $count = 0;
            foreach (new FilesystemIterator($folder, FilesystemIterator::SKIP_DOTS) as $item) {
                if (++$count > 1000 || ! preg_match('/\A(?:[a-f0-9]{64}\.pdf|[a-f0-9-]{36}\.tmp)\z/D', $item->getFilename())) {
                    throw new RuntimeException('unsafe_path');
                }
                $paths[] = 'previews/'.$file->id.'/'.$item->getFilename();
            }
        }
        $result = [];
        foreach (array_unique($paths) as $path) {
            $result[$path] = $this->safe($path);
        }

        return $result;
    }

    public function safe(string $relative): string
    {
        if (str_contains($relative, '\\') || preg_match('~(?:^|/)\.\.?(?:/|$)~', $relative) || ! preg_match('~\A[a-zA-Z0-9/_\-.]+\z~D', $relative)) {
            throw new RuntimeException('unsafe_path');
        }
        $configured = rtrim(Storage::disk('candidate-files')->path(''), '/\\');
        $root = realpath($configured);
        if ($root === false || is_link($configured) || $root !== str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $configured)) {
            throw new RuntimeException('storage_unavailable');
        }
        $path = $root;
        foreach (explode('/', $relative) as $part) {
            $path .= DIRECTORY_SEPARATOR.$part;
            clearstatcache(true, $path);
            if (is_link($path) || (file_exists($path) && realpath($path) !== $path)) {
                throw new RuntimeException('unsafe_path');
            }
        }

        return $path;
    }

    public function delete(string $relative): void
    {
        $path = $this->safe($relative);
        if (! file_exists($path)) {
            return;
        }
        if (! is_file($path) || ! Storage::disk('candidate-files')->delete($relative)) {
            throw new RuntimeException('file_delete_failed');
        }
        clearstatcache(true, $path);
        if (file_exists($path) || is_link($path)) {
            throw new RuntimeException('file_delete_failed');
        }
    }
}
