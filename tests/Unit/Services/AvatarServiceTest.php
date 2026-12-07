<?php

/*
 * This file is part of CommSy.
 *
 * (c) Matthias Finck, Dirk Fust, Oliver Hankel, Iver Jackewitz, Michael Janneck,
 * Martti Jeenicke, Detlev Krause, Irina L. Marinescu, Timo Nolte, Bernd Pape,
 * Edouard Simon, Monique Strauss, Jose Mauel Gonzalez Vazquez, Johannes Schultze
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Tests\Unit\Services;

use App\Account\AccountSettingsManager;
use App\Repository\UserRepository;
use App\Services\AvatarService;
use OzdemirBurak\Iris\Color\Rgb;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

class AvatarServiceTest extends TestCase
{
    /**
     * The former colour, read from the hex digits of a checksum, lost its
     * leading zeros and was no colour at all for these ids.
     *
     * @return iterable<string, array{string}>
     */
    public static function userIds(): iterable
    {
        yield 'five hex digits before' => ['user1875'];
        yield 'four hex digits before' => ['user128466'];
        yield 'two hex digits before' => ['user11208723'];
        yield 'three hex digits before' => ['user1494060'];
        yield 'an ordinary id' => ['jdoe'];
        yield 'an empty id' => [''];
    }

    #[DataProvider('userIds')]
    public function testEveryIdGetsALightColourOfItsOwnHue(string $userId): void
    {
        $color = $this->service()->colorOf($userId);

        foreach ($color as $channel) {
            $this->assertGreaterThanOrEqual(0, $channel);
            $this->assertLessThanOrEqual(255, $channel);
        }
        $hsl = (new Rgb(sprintf('rgb(%d,%d,%d)', $color['red'], $color['green'], $color['blue'])))->toHsl();
        $this->assertEqualsWithDelta(85, $hsl->lightness(), 1, 'every placeholder is equally light');
        $this->assertEqualsWithDelta(60, $hsl->saturation(), 2, 'and equally saturated');
    }

    public function testTheSameIdKeepsItsColourAndOthersDiffer(): void
    {
        $service = $this->service();

        $this->assertSame($service->colorOf('jdoe'), $service->colorOf('jdoe'));
        $this->assertNotSame($service->colorOf('jdoe'), $service->colorOf('mmuster'));
    }

    private function service(): AvatarService
    {
        return new AvatarService(
            $this->createStub(AccountSettingsManager::class),
            $this->createStub(UserRepository::class),
            new ParameterBag(['kernel.project_dir' => '/app']),
        );
    }
}
