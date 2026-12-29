<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Search\Excerpt;
use PHPUnit\Framework\TestCase;

/** The words around what the search found. */
final class ExcerptTest extends TestCase
{
    public function testShowsTheFirstFieldThatHasAWordWhichTheRowDoesNot(): void
    {
        $fields = ['address' => 'Mestni trg 1', 'access' => "Vhod je z dvorišča.\n\nKljuč ima  hišnik.", 'remarks' => 'Hišnik je prijazen.'];

        self::assertSame(
            ['label' => 'access', 'before' => 'Vhod je z dvorišča. Ključ ima ', 'match' => 'hišni', 'after' => 'k.'],
            Excerpt::of($fields, ['avditorij', 'HISNI'], 'Avditorij Škofja Loka'),
            'Without accents and in any case, as the database finds it, and with the text as one line.',
        );
        self::assertNull(Excerpt::of($fields, ['avditorij', 'loka'], 'Avditorij Škofja Loka'), 'The row says it all.');
        self::assertNull(Excerpt::of($fields, ['zaodrje'], 'Avditorij'), 'Found by something that isn\'t among the fields.');
        self::assertNull(Excerpt::of(['remarks' => null], [''], 'Avditorij'));
    }

    public function testCutsALongTextAtWholeWords(): void
    {
        $text = 'Stikalo za dvoransko luč je v tonski kabini, ki je bila zaklenjena. Ključ ima samo hišnik, ki ga ob nedeljah ni, zato je občinstvo pol ure čakalo pred vrati.';
        $found = Excerpt::of(['problems' => $text], ['hisnik'], '');

        self::assertSame(['label' => 'problems', 'before' => '… ki je bila zaklenjena. Ključ ima samo ', 'match' => 'hišnik', 'after' => ', ki ga ob nedeljah ni, zato je občinstvo …'], $found);
        self::assertSame(['label' => 'problems', 'before' => '', 'match' => 'Stikalo', 'after' => ' za dvoransko luč je v tonski kabini, ki je …'], Excerpt::of(['problems' => $text], ['stikalo'], ''));
        self::assertSame(['label' => 'problems', 'before' => '… ni, zato je občinstvo pol ure čakalo pred ', 'match' => 'vrati', 'after' => '.'], Excerpt::of(['problems' => $text], ['vrati'], ''));
    }

    /** "ß" is two letters to the database, and the place in the text still has to be right. */
    public function testALetterThatBecomesTwo(): void
    {
        self::assertSame(
            ['label' => 'address', 'before' => 'Große ', 'match' => 'Straße', 'after' => ' 4'],
            Excerpt::of(['address' => 'Große Straße 4'], ['strasse'], 'Stadthalle'),
        );
        self::assertSame(
            ['label' => 'address', 'before' => 'Große Straße, ', 'match' => 'Čćđ', 'after' => ''],
            Excerpt::of(['address' => 'Große Straße, Čćđ'], ['ccd'], ''),
        );
    }
}
