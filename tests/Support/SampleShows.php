<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Support;

/** Invented shows as Linux Show Player saves them. */
final class SampleShows
{
    /**
     * @param array<string, mixed> ...$cues what differs from the defaults
     */
    public static function show(array ...$cues): string
    {
        $all = [];
        foreach (array_values($cues) as $index => $cue) {
            $all[] = [...['_type_' => 'GstMediaCue', 'id' => 'cue-'.$index, 'index' => $index, 'name' => 'Cue '.$index, 'description' => '', 'stylesheet' => '', 'next_action' => 'DoNothing', 'duration' => 0, 'pre_wait' => 0, 'post_wait' => 0, 'fadein_duration' => 0, 'fadeout_duration' => 0, 'triggers' => []], ...$cue];
        }

        return json_encode(['cues' => $all, 'meta' => ['version' => '0.6.5', 'plugins' => ['ListLayout' => '0.6.5']], 'session' => ['layout_type' => 'ListLayout', 'layout' => []]], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param array<string, mixed> $more
     *
     * @return array<string, mixed>
     */
    public static function sound(string $uri, float $volume = 1.0, array $more = []): array
    {
        return ['media' => ['duration' => 0, 'loop' => 0, 'start_time' => 0, 'stop_time' => 0, 'pipe' => ['UriInput', 'Volume', 'AutoSink'], 'elements' => ['UriInput' => ['uri' => $uri], 'Volume' => ['volume' => $volume, 'normal_volume' => 1.0, 'mute' => false]], ...$more]];
    }

    public static function theatre(): string
    {
        return self::show(
            ['id' => 'dez', 'name' => 'Dež', 'description' => 'Ko **Ana** odpre okno.<br />*Počasi.*', 'duration' => 133000, 'fadein_duration' => 4, 'fadeout_duration' => 2.5, 'stylesheet' => 'font-size:10pt;background-color:#2f6f4f;', ...self::sound('Zvok/Dež.wav', 0.5, ['loop' => -1])],
            ['id' => 'stop', 'name' => 'Dež ven', '_type_' => 'IndexActionCue', 'relative' => true, 'target_index' => -1, 'action' => 'FadeOutStop', 'description' => '»Zapri, mrzlo je!«'],
            ['id' => 'grom', 'name' => 'Grom', 'duration' => 8000, 'next_action' => 'TriggerAfterWait', 'post_wait' => 1.5, 'triggers' => ['Stopped' => [['dez', 'Start'], ['ni-ga', 'Stop']]], ...self::sound('file:///home/tehnik/Prenosi/Grom%20blizu.wav')],
            ['id' => 'luc', 'name' => 'Luč ugasne', '_type_' => 'CommandCue', 'command' => 'luci --vse 0'],
            ['id' => 'nic', 'name' => 'V prazno', '_type_' => 'IndexActionCue', 'relative' => false, 'target_index' => 40, 'action' => 'Stop', 'next_action' => 'TriggerAfterEnd'],
        );
    }
}
