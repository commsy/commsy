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

namespace App\Services;

use App\Account\AccountSetting;
use App\Account\AccountSettingsManager;
use App\Entity\Account;
use App\Repository\UserRepository;
use OzdemirBurak\Iris\Color\Hsl;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

/**
 * The placeholder picture of a person without an own one: their initials on a
 * background colour that follows from the user id.
 */
class AvatarService
{
    /** Every placeholder shares saturation and lightness; only the hue differs. */
    private const int SATURATION = 60;
    private const int LIGHTNESS = 85;

    private const int IMAGE_SIZE = 100;

    private string $kernelProjectDir;

    public function __construct(
        private readonly AccountSettingsManager $settingsManager,
        private readonly UserRepository $userRepository,
        ParameterBagInterface $parameterBag
    ) {
        $this->kernelProjectDir = $parameterBag->get('kernel.project_dir');
    }

    public function getAvatar(int $itemId): false|string
    {
        $user = $this->userRepository->find($itemId);
        $account = $user?->getAccount();
        if (null === $user || null === $account) {
            return false;
        }

        return $this->initialsAvatar($account, (string) $user->getUserId());
    }

    /**
     * The background colour of a user id: the same id always gets the same
     * colour, and any id gets a valid one.
     *
     * @return array{red: int, green: int, blue: int}
     */
    public function colorOf(string $userId): array
    {
        $hue = crc32($userId) % 360;
        $rgb = (new Hsl(sprintf('hsl(%d,%d%%,%d%%)', $hue, self::SATURATION, self::LIGHTNESS)))->toRgb();

        return ['red' => (int) $rgb->red(), 'green' => (int) $rgb->green(), 'blue' => (int) $rgb->blue()];
    }

    public function getUnknownUserImage(): false|string
    {
        return file_get_contents($this->kernelProjectDir.'/src/Resources/img/user_unknown.gif');
    }

    private function initialsAvatar(Account $account, string $userId): false|string
    {
        $customInitials = $this->settingsManager->getSetting($account, AccountSetting::CUSTOM_INITIALS)['initials'];
        $initialString = !empty($customInitials) ? $customInitials : $account->getDefaultInitials();

        $image = imagecreate(self::IMAGE_SIZE, self::IMAGE_SIZE);
        $fontSize = mb_strlen($initialString, 'UTF8') <= 2 ? 38 : 29;

        $background = $this->colorOf($userId);
        imagefill($image, 0, 0, imagecolorallocate($image, $background['red'], $background['green'], $background['blue']));
        $textColor = imagecolorallocate($image, 120, 120, 120);

        $font = $this->kernelProjectDir.'/src/Resources/fonts/LiberationSans-Regular.ttf';
        $textBox = imagettfbbox($fontSize, 0, $font, $initialString);
        $textWidth = $textBox[2] - $textBox[0];
        $textHeight = $textBox[7] - $textBox[1];

        // centre the text (imagettftext expects ints)
        $x = (int) ((self::IMAGE_SIZE / 2) - ($textWidth / 2));
        $y = (int) ((self::IMAGE_SIZE / 2) - ($textHeight / 2));
        imagettftext($image, $fontSize, 0, $x, $y, $textColor, $font, $initialString);

        ob_start();
        imagepng($image);

        return ob_get_clean();
    }
}
