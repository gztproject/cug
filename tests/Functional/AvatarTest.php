<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\CrewRole;
use App\Tests\Support\SampleFiles;
use PHPUnit\Framework\Attributes\DataProvider;

/** The badge at the top of the page: initials, or a picture of one's own. */
final class AvatarTest extends AppTestCase
{
    private User $nina;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nina = $this->user('nina', ['sever' => CrewRole::Editor])->setName('Nina Izmišljena');
        $this->em()->flush();
        $this->signIn($this->nina);
    }

    public function testTheBadgeHasInitialsUntilThereIsAPicture(): void
    {
        $badge = $this->get('/venues')->filter('.site-account');
        self::assertSame('NI', $badge->filter('.person')->text());
        self::assertSame('Moj profil: Nina Izmišljena', $badge->filter('.visually-hidden')->text());

        // Held sideways, with a location. Upright, the red corner is at the top right.
        $this->upload(SampleFiles::upload('jaz.jpg', SampleFiles::photo(400, 200, 6)));
        self::assertResponseRedirects('/account');
        $address = $this->address();

        $this->signIn($this->user('drago', ['sever' => CrewRole::Viewer]));
        $page = $this->get('/crews/'.$this->crew('sever')->getId());
        self::assertSame([$address], $page->filter('#members img.person')->extract(['src']), 'Others in the crew see it.');
        $this->get($address);
        $response = $this->client->getResponse();
        self::assertSame('image/webp', $response->headers->get('Content-Type'));
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertSame('86400', $response->headers->getCacheControlDirective('max-age'));
        $picture = (string) $response->getContent();
        self::assertStringNotContainsString('EXIF', $picture);
        self::assertLessThan(20_000, \strlen($picture));
        $image = imagecreatefromstring($picture);
        self::assertNotFalse($image);
        self::assertSame([256, 256], [imagesx($image), imagesy($image)]);
        self::assertSame(['blue', 'red'], [self::colour($image, 20, 20), self::colour($image, 235, 20)]);

        self::assertSame(0, $this->rows('activity_entry', "changed_fields::text LIKE '%avatar%'"), 'That is nobody else\'s business.');
    }

    public function testAnotherPictureHasAnotherAddressAndRemovingBringsTheInitialsBack(): void
    {
        $this->upload(SampleFiles::upload('jaz.heic', SampleFiles::heic()));
        $first = $this->address();
        $this->upload(SampleFiles::upload('jaz.png', self::png(30, 30)));
        $second = $this->address();
        self::assertNotSame($first, $second);
        $this->get($first);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $this->rows('avatar'));

        $this->client->submit($this->get('/account')->filter('form[action="/account/picture/remove"]')->form());
        self::assertResponseRedirects('/account');
        self::assertSame('NI', $this->get('/account')->filter('.site-account .person')->text());
        self::assertSame(0, $this->rows('avatar'));
        $this->get($second);
        self::assertResponseStatusCodeSame(404);
    }

    public function testItIsOnlyForWhoeverIsSignedInAndGoesWithThePerson(): void
    {
        $this->upload(SampleFiles::upload('jaz.jpg', SampleFiles::photo()));
        $address = $this->address();
        $this->client->getCookieJar()->clear();
        $this->get($address);
        self::assertResponseRedirects('http://localhost/login');

        $this->db()->executeStatement('DELETE FROM app_user WHERE id = ?', [$this->nina->getId()->toRfc4122()]);
        self::assertSame(0, $this->rows('avatar'));
    }

    public function testSomebodyWithoutACrewStillHasTheirs(): void
    {
        $this->upload(SampleFiles::upload('jaz.jpg', SampleFiles::photo()));
        $address = $this->address();
        $this->db()->executeStatement('DELETE FROM crew_membership');
        $this->em()->clear();

        self::assertSame($address, $this->get('/account')->filter('.person-head img')->attr('src'));
        $this->get($address);
        self::assertResponseIsSuccessful();
    }

    #[DataProvider('unreadable')]
    public function testWhatIsNoPictureIsRefused(string $name, string $contents): void
    {
        $this->upload(SampleFiles::upload($name, $contents));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#picture', 'Te slike ni mogoče prebrati.');
        self::assertSame(0, $this->rows('avatar'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function unreadable(): iterable
    {
        yield 'SVG with a script' => ['jaz.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'];
        yield 'a page called a photo' => ['jaz.jpg', '<!doctype html><script>alert(1)</script>'];
        yield 'a photo that broke off' => ['jaz.png', substr(self::png(300, 300), 0, 60)];
        $png = self::png(10, 10);
        $header = 'IHDR'.pack('NN', 60000, 60000).substr($png, 24, 5);
        yield 'one that claims to be enormous' => ['jaz.png', substr($png, 0, 12).$header.pack('N', crc32($header)).substr($png, 33)];
        yield 'a broken HEIC' => ['jaz.heic', substr(SampleFiles::heic(), 0, 600)];
    }

    private function upload(\Symfony\Component\HttpFoundation\File\UploadedFile $file): void
    {
        $this->get('/account');
        $this->submit('avatar', [], ['picture' => $file]);
    }

    private function address(): string
    {
        return (string) $this->get('/account')->filter('.site-account img.person')->attr('src');
    }

    private static function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private static function colour(\GdImage $image, int $x, int $y): string
    {
        $colour = imagecolorsforindex($image, (int) imagecolorat($image, $x, $y));

        return $colour['red'] > $colour['blue'] ? 'red' : 'blue';
    }
}
