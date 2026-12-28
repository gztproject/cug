<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Cues;

/** Looks for what goes wrong quietly: the program doesn't say anything when a target is missing. */
final class CueChecks
{
    /** Fades to these end in a cut when the cue has no time for it. */
    private const array FADES_OUT = ['FadeOutStop', 'FadeOutPause', 'FadeOutInterrupt'];

    /** @return list<CueWarning> in the order of the cues */
    public static function of(ShowFile $show): array
    {
        $warnings = [];
        $last = \count($show->cues);
        foreach ($show->cues as $cue) {
            foreach ($cue->targets as $target) {
                $other = $show->at($target->position);
                if (null === $other) {
                    $warnings[] = new CueWarning($cue, null === $target->when ? 'cue.check.no_target' : 'cue.check.no_trigger_target');
                } elseif (\in_array($target->action, self::FADES_OUT, true) && 0.0 === $other->fadeOut && null !== $other->audio) {
                    $warnings[] = new CueWarning($cue, 'cue.check.no_fade', ['name' => $other->position.' '.$other->name]);
                }
            }
            if (!$show->isCart && $cue->triggersNext() && $cue->position === $last) {
                $warnings[] = new CueWarning($cue, 'cue.check.no_next');
            }
            if ('TriggerAfterEnd' === $cue->next && -1 === $cue->audio?->loop) {
                $warnings[] = new CueWarning($cue, 'cue.check.never_ends');
            }
            if (null !== $cue->audio && '' === $cue->audio->path) {
                $warnings[] = new CueWarning($cue, 'cue.check.no_audio');
            } elseif (false === $cue->audio?->isInside) {
                $warnings[] = new CueWarning($cue, 'cue.check.outside', ['path' => $cue->audio->path]);
            }
            if ($cue->isCommand()) {
                $warnings[] = new CueWarning($cue, 'cue.check.command');
            }
        }

        return $warnings;
    }
}
