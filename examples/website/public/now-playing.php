<?php

declare(strict_types=1);

/*
 * What is playing now, as JSON. The answer is null when that is not known, or during an ad.
 */

use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Link\ServiceLink;

require __DIR__ . '/../Station.php';

$history = new Station()->history;
$play = $history->nowPlaying(Station::ID);
$details = $play === null ? null : $history->details([$play])[0];

header('Content-Type: application/json');
header('Cache-Control: public, max-age=10');

echo json_encode($details === null ? null : [
    'artist' => $details->artist,
    'title' => $details->title,
    'album' => $details->album,
    'artwork' => ($details->artwork[0] ?? null)?->url,
    'links' => array_map(static fn(ServiceLink $link): array => [
        'name' => match ($link->service) {
            Service::AppleMusic => 'Apple Music',
            Service::AmazonMusic => 'Amazon Music',
            Service::YouTubeMusic => 'YouTube Music',
            default => $link->service->name,
        },
        'url' => $link->url,
    ], $details->links),
], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
