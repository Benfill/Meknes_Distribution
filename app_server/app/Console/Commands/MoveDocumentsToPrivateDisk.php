<?php

namespace App\Console\Commands;

use App\Models\ClientFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MoveDocumentsToPrivateDisk extends Command
{
    protected $signature = 'documents:make-private';

    protected $description = 'Move client documents that are still on another disk to the private disk';

    public function handle(): int
    {
        $target = Storage::disk(ClientFile::DISK);
        $moved = 0;
        $missing = 0;

        Media::where('model_type', (new ClientFile)->getMorphClass())
            ->where('disk', '!=', ClientFile::DISK)
            ->eachById(function (Media $media) use ($target, &$moved, &$missing) {
                $source = Storage::disk($media->disk);
                $path = $media->getPathRelativeToRoot();

                if (!$source->exists($path)) {
                    $this->warn("Media $media->id: file not found, skipped.");
                    $missing++;
                    return;
                }

                $target->writeStream($path, $source->readStream($path));

                // Delete the original only once the copy is complete
                if ($target->size($path) !== $source->size($path)) {
                    $this->error("Media $media->id: incomplete copy, the original was kept.");
                    $missing++;
                    return;
                }

                $media->disk = ClientFile::DISK;
                $media->conversions_disk = ClientFile::DISK;
                $media->saveQuietly();
                $source->delete($path);
                $moved++;
            });

        Cache::forget('client_files');
        $this->info("$moved documents moved, $missing not moved.");

        return $missing === 0 ? self::SUCCESS : self::FAILURE;
    }
}
