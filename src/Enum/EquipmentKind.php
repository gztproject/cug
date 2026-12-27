<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/**
 * Where a piece of equipment belongs, in the order in which it is shown. What exactly it is stays free text.
 *
 * The values are in the database and in exchange files, so they are never renamed. Each begins with its group.
 */
enum EquipmentKind: string
{
    case SoundSystem = 'sound_system';
    case SoundMonitor = 'sound_monitor';
    case SoundConsole = 'sound_console';
    case SoundMicrophone = 'sound_microphone';
    case SoundOther = 'sound_other';

    case LightFixture = 'light_fixture';
    case LightConsole = 'light_console';
    case LightDimmer = 'light_dimmer';
    case LightControl = 'light_control';
    case LightEffect = 'light_effect';
    case LightOther = 'light_other';

    case VideoProjector = 'video_projector';
    case VideoScreen = 'video_screen';
    case VideoCamera = 'video_camera';
    case VideoControl = 'video_control';
    case VideoOther = 'video_other';

    case Rigging = 'other_rigging';
    case Stage = 'other_stage';
    case Power = 'other_power';
    case Intercom = 'other_intercom';
    case Other = 'other_other';

    public function group(): EquipmentGroup
    {
        return EquipmentGroup::from(explode('_', $this->value)[0]);
    }

    /** A translation key. */
    public function label(): string
    {
        return 'equipment.kind_'.$this->value;
    }
}
