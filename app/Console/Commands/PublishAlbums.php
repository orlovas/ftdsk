<?php

namespace App\Console\Commands;

use App\Services\AlbumPublisher;
use Illuminate\Console\Command;

/**
 * Paskelbia albumus, kurių įkėlimas ir apdorojimas baigėsi (žr. AlbumPublisher).
 * Pagal tvarkaraštį (routes/console.php).
 */
class PublishAlbums extends Command
{
    protected $signature = 'ftdsk:publish-albums';

    protected $description = 'Paskelbia albumus, kurių įkėlimas ir apdorojimas baigėsi';

    public function handle(AlbumPublisher $publisher): int
    {
        $this->line('published: '.$publisher->publishFinished());

        return self::SUCCESS;
    }
}
