<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Cues;

use Symfony\Contracts\Translation\TranslatorInterface;

/** Says in words what a cue does. */
final readonly class CuePresenter
{
    private const array USUAL_ACTIONS = ['Start', 'FadeInStart', 'Stop', 'FadeOutStop'];
    private const array ACTIONS = ['Default', 'FadeIn', 'FadeOut', 'FadeInStart', 'FadeInResume', 'FadeOutPause', 'FadeOutStop', 'FadeOutInterrupt', 'Interrupt', 'Start', 'Resume', 'Pause', 'Stop', 'DoNothing', 'LoopRelease', 'SeekCue', 'VolumeControl'];
    private const array TYPES = ['GstMediaCue', 'IndexActionCue', 'CollectionCue', 'SeekCue', 'VolumeControl', 'StopAll', 'CommandCue', 'MidiCue', 'OscCue'];
    private const array EVENTS = ['Started', 'Paused', 'Stopped', 'Ended'];
    private const array NEXT = ['TriggerAfterWait', 'TriggerAfterEnd', 'SelectAfterWait', 'SelectAfterEnd'];

    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function type(Cue $cue): string
    {
        return \in_array($cue->type, self::TYPES, true) ? $this->translator->trans('cue.type.'.$cue->type) : $cue->type;
    }

    /**
     * Only what isn't as usual.
     *
     * @param bool $numbered with the places of other cues. Not for comparing, because they shift.
     *
     * @return array<string, string> by a translation key that says what it is
     */
    public function facts(Cue $cue, ShowFile $show, bool $numbered = true): array
    {
        $facts = ['cue.audio' => $this->audio($cue)];
        if (null !== $cue->audio && 0.0 !== $cue->audio->volume) {
            $facts['cue.volume'] = null === $cue->audio->volume ? $this->say('silent') : $this->say('decibels', ['level' => $cue->audio->volume]);
        }
        $does = [];
        $reacts = [];
        foreach ($cue->targets as $target) {
            $other = $show->at($target->position);
            $name = null === $other ? $this->say('missing_target') : ($numbered ? $other->position.' ' : '').$other->name;
            $text = $this->action($target->action).': '.$name;
            if (null === $target->when) {
                $does[] = $text;
            } else {
                $when = \in_array($target->when, self::EVENTS, true) ? $this->say('when.'.$target->when) : $target->when;
                $reacts[] = $when.', '.mb_lcfirst($text);
            }
        }
        $facts['cue.does'] = implode("\n", $does);
        $facts['cue.detail'] = match (true) {
            '' === $cue->detail && 'VolumeControl' === $cue->type => $this->say('silent'),
            '' === $cue->detail => '',
            'StopAll' === $cue->type => $this->action($cue->detail),
            'SeekCue' === $cue->type => $this->time((int) $cue->detail),
            'VolumeControl' === $cue->type => $this->say('decibels', ['level' => (float) $cue->detail]),
            default => $cue->detail,
        };
        $facts['cue.pre_wait'] = $cue->preWait > 0 ? $this->say('seconds', ['seconds' => $cue->preWait]) : '';
        $facts['cue.fade_in'] = $cue->fadeIn > 0 ? $this->say('seconds', ['seconds' => $cue->fadeIn]) : '';
        $facts['cue.fade_out'] = $cue->fadeOut > 0 ? $this->say('seconds', ['seconds' => $cue->fadeOut]) : '';
        $facts['cue.start'] = \in_array($cue->startAction, self::USUAL_ACTIONS, true) ? '' : $this->action($cue->startAction);
        $facts['cue.stop'] = \in_array($cue->stopAction, self::USUAL_ACTIONS, true) ? '' : $this->action($cue->stopAction);
        $facts['cue.next'] = \in_array($cue->next, self::NEXT, true) ? $this->say('next_action.'.$cue->next, ['seconds' => $cue->postWait]) : '';
        $facts['cue.triggers'] = implode("\n", $reacts);

        return array_filter($facts, static fn (string $fact): bool => '' !== $fact);
    }

    private function audio(Cue $cue): string
    {
        if (null === $cue->audio) {
            return '';
        }
        $parts = ['' === $cue->audio->path ? $this->say('no_audio') : $cue->audio->name()];
        if ($cue->duration > 0) {
            $parts[] = $this->time($cue->duration);
        }
        if ($cue->audio->start > 0) {
            $parts[] = $this->say('from', ['time' => $this->time($cue->audio->start)]);
        }
        if ($cue->audio->stop > 0) {
            $parts[] = $this->say('until', ['time' => $this->time($cue->audio->stop)]);
        }
        if (0 !== $cue->audio->loop) {
            $parts[] = $cue->audio->loop < 0 ? $this->say('loops') : $this->say('repeats', ['count' => $cue->audio->loop]);
        }

        return implode(', ', $parts);
    }

    private function action(string $action): string
    {
        return \in_array($action, self::ACTIONS, true) ? $this->say('action.'.$action) : $action;
    }

    private function time(int $milliseconds): string
    {
        $seconds = intdiv($milliseconds + 500, 1000);

        return $seconds < 3600 ? \sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60) : \sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
    }

    /** @param array<string, int|float|string> $parameters */
    private function say(string $key, array $parameters = []): string
    {
        return $this->translator->trans('cue.'.$key, $parameters);
    }
}
