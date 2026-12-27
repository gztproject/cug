<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\VenueFeedback;
use App\Enum\CrewRole;
use App\Enum\FeedbackStatus;

final class FeedbackTest extends AppTestCase
{
    public function testAVisitorConfirmsThatAVenueIsStillCurrent(): void
    {
        $venue = $this->venue($this->user('nina', ['north' => CrewRole::Editor]), 'north', true);
        $visitor = $this->user('sara', ['south' => CrewRole::Viewer]);
        $this->signIn($visitor);
        self::assertStringContainsString('Nobody has confirmed this yet', $this->get('/venues/'.$venue->getId())->text());

        $this->client->request('POST', '/venues/'.$venue->getId().'/still-current', ['_token' => $this->actionToken($venue)]);

        $venue = $this->again($venue);
        self::assertSame('Sara', $venue->getLastCheckedBy()?->getName());
        self::assertNotNull($venue->getLastCheckedAt());
        self::assertStringNotContainsString('Nobody has confirmed this yet', $this->get('/venues/'.$venue->getId())->text());
    }

    public function testAVisitorReportsAChangeAndTheKeeperSettlesIt(): void
    {
        $editor = $this->user('nina', ['north' => CrewRole::Editor]);
        $venue = $this->venue($editor, 'north', true);
        $this->signIn($this->user('sara', ['south' => CrewRole::Viewer]));

        $this->get('/venues/'.$venue->getId().'/something-changed');
        $this->submit('feedback', ['message' => '']);
        self::assertResponseStatusCodeSame(422, 'A report has to say what changed.');
        $this->submit('feedback', ['topic' => 'rigging', 'message' => 'Bar 3 is out of use.']);
        self::assertResponseStatusCodeSame(303);

        $page = $this->get('/venues/'.$venue->getId());
        self::assertStringContainsString('Bar 3 is out of use.', $page->text());
        self::assertCount(0, $page->filter('form[action*="/feedback/"]'), 'Only the keeper settles it.');
        self::assertNull($this->again($venue)->getLastCheckedAt(), 'A reported change is no confirmation.');

        $this->signIn($editor);
        $feedback = $this->em()->getRepository(VenueFeedback::class)->findOneBy([]);
        self::assertNotNull($feedback);
        $this->client->request('POST', '/feedback/'.$feedback->getId().'/accept', ['_token' => $this->actionToken($venue)]);

        self::assertSame(FeedbackStatus::Accepted, $this->again($feedback)->getStatus());
        self::assertSame('Nina', $this->again($venue)->getLastCheckedBy()?->getName());
        self::assertStringNotContainsString('Bar 3 is out of use.', $this->get('/venues/'.$venue->getId())->text());
    }
}
