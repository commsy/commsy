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

namespace App\Controller;

use App\Entity\Account;
use App\Entity\AuthSource;
use App\Entity\AuthSourceLocal;
use App\Entity\Portal;
use App\Entity\Server;
use App\Form\Model\LocalAccount;
use App\Form\Model\RequestAccounts;
use App\Form\Type\PasswordChangeType;
use App\Form\Type\RequestAccountsType;
use App\Form\Type\RequestPasswordResetType;
use App\Mail\Mailer;
use App\Mail\RecipientFactory;
use App\Model\Password;
use App\Model\ResetPasswordToken;
use App\Security\AbstractCommsyAuthenticator;
use App\Services\LegacyEnvironment;
use DateInterval;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\Persistence\ManagerRegistry;
use Exception;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Contracts\Translation\TranslatorInterface;

class SecurityController extends AbstractController
{
    #[Route(path: '/admin')]
    public function admin(): Response
    {
        /** @var Account $user */
        $user = $this->getUser();

        // If the user is not authenticated, redirect to admin login
        if (null === $user) {
            return $this->redirectToRoute('app_login', [
                'context' => 'server',
            ]);
        }

        // Redirect to portal overview for now
        return $this->redirectToRoute('app_server_show');
    }

    #[Route(path: '/login/{context}/{authSourceId?}', name: 'app_login', priority: -1)]
    public function login(
        AuthenticationUtils $authenticationUtils,
        EntityManagerInterface $entityManager,
        Request $request,
        string $context = 'server',
        #[MapEntity(class: AuthSource::class, mapping: ['authSourceId' => 'id'])]
        ?AuthSource $authSource = null
    ): Response {
        // get the login error if there is one
        $error = $authenticationUtils->getLastAuthenticationError();

        // last username entered by the user
        $lastUsername = $authenticationUtils->getLastUsername();

        if ('server' !== $context) {
            $portal = $entityManager->getRepository(Portal::class)->find($context);
            if (!$portal) {
                throw $this->createNotFoundException('Portal not found');
            }

            if ($authSource && $authSource->getPortal() === $portal) {
                $preSelectAuthSourceId = $authSource->getId();
            }
        } else {
            $lastUsername = 'root';
        }

        if ($request->hasSession() && ($session = $request->getSession())->has(AbstractCommsyAuthenticator::LAST_SOURCE)) {
            $lastSource = $session->get(AbstractCommsyAuthenticator::LAST_SOURCE);
            $session->remove(AbstractCommsyAuthenticator::LAST_SOURCE);
        }

        $server = $entityManager->getRepository(Server::class)->getServer();

        return $this->render('security/login.html.twig', [
            'last_username' => $lastUsername,
            'error' => $error,
            'context' => $context,
            'portal' => $portal ?? null,
            'server' => $server,
            'lastSource' => $lastSource ?? null,
            'preSelectAuthSourceId' => $preSelectAuthSourceId ?? null,
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route(path: '/logout', name: 'app_logout', methods: ['GET'])]
    public function logout(): never
    {
        // controller can be blank: it will never be executed!
        throw new Exception('Don\'t forget to activate logout in security.yaml');
    }

    /**
     * Landing route for ending an account take-over.
     *
     * The firewall processes `_switch_user=_exit` before this controller runs and
     * redirects back here without the parameter, so this action always executes as
     * the restored original account. Pointing the exit link at a plain route rather
     * than at logout above is what keeps that original login alive.
     */
    #[Route(path: '/takeover/end', name: 'app_takeover_end', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED')]
    public function endTakeover(Request $request): RedirectResponse
    {
        $session = $request->getSession();

        // Drop the fallbacks UserProvider consults while a take-over is active.
        $session->remove('takeover_context');
        $session->remove('takeover_authSourceId');

        return $this->redirectToRoute('app_helper_portalenter', [
            'context' => $session->get('context', 'server'),
        ]);
    }

    #[Route(path: '/login/{portalId}/request_accounts')]
    public function requestAccounts(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        LegacyEnvironment $legacyEnvironment,
        Mailer $mailer,
        TranslatorInterface $symfonyTranslator,
        ManagerRegistry $managerRegistry
    ): Response {
        $requestAccounts = new RequestAccounts($portal->getId());
        $form = $this->createForm(RequestAccountsType::class, $requestAccounts);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $clickedButtonName = $form->getClickedButton()->getName();

            if ('cancel' === $clickedButtonName) {
                return $this->redirectToRoute('app_login', [
                    'context' => $portal->getId(),
                ]);
            }

            if ('submit' === $clickedButtonName) {
                $accountsRepository = $managerRegistry->getRepository(Account::class);
                $matchingAccounts = $accountsRepository->findByEmailAndPortalId(
                    $requestAccounts->getEmail(),
                    $portal->getId()
                );

                if ($matchingAccounts) {
                    $usernames = [];
                    foreach ($matchingAccounts as $matchingAccount) {
                        /* @var Account $matchingAccount */
                        $usernames[] = $matchingAccount->getUsername();
                    }

                    $subject = $symfonyTranslator->trans('mail.account_forget_subject', [], 'mail');
                    $body = $symfonyTranslator->trans('mail.account_forget_body', ['p1' => $portal->getTitle(), 'p2' => implode(', ', $usernames)], 'mail');
                    $body .= '. <br><br>'.$symfonyTranslator->trans('mail.goodbye', ['room_type' => 'community', 'p1' => 'CommSy', 'p2' => $portal->getTitle()], 'mail');

                    $mailer->sendRaw(
                        $subject,
                        nl2br($body),
                        RecipientFactory::createFromAccount($matchingAccounts[0]),
                        $portal->getTitle()
                    );

                    $flashMessage = $symfonyTranslator->trans(
                        'login.request_accounts_success',
                        ['%email%' => $requestAccounts->getEmail()],
                        'login'
                    );
                } else {
                    $flashMessage = $symfonyTranslator->trans('login.request_accounts_none', [], 'login');
                }

                $this->addFlash('primary', strip_tags($flashMessage));

                return $this->redirectToRoute('app_login', [
                    'context' => $portal->getId(),
                ]);
            }
        }

        return $this->render('security/request_accounts.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws NonUniqueResultException
     */
    #[Route(path: '/login/{portalId}/request_password_reset')]
    public function requestPasswordReset(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        LegacyEnvironment $legacyEnvironment,
        Mailer $mailer,
        RouterInterface $router,
        ManagerRegistry $managerRegistry,
        TranslatorInterface $symfonyTranslator
    ): Response {
        $localAccount = new LocalAccount($portal->getId());
        $form = $this->createForm(RequestPasswordResetType::class, $localAccount);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $clickedButtonName = $form->getClickedButton()->getName();

            if ('cancel' === $clickedButtonName) {
                return $this->redirectToRoute('app_login', [
                    'context' => $portal->getId(),
                ]);
            }

            if ('submit' === $clickedButtonName) {
                $localSource = $managerRegistry->getRepository(AuthSourceLocal::class)
                    ->findOneBy([
                        'portal' => $localAccount->getPortal()?->getId(),
                        'enabled' => 1,
                    ]);
                $localAccount = $managerRegistry->getRepository(Account::class)
                    ->findOneByCredentials(
                        $localAccount->getUsername(),
                        $localSource->getPortal(),
                        $localSource
                    );

                $expiresAt = new DateTime();
                $expiresAt->add(new DateInterval('PT15M'));

                $session = $request->getSession();
                if ($session->has('ResetPasswordToken')) {
                    $session->remove('ResetPasswordToken');
                }

                $resetPasswordToken = new ResetPasswordToken(
                    uniqid(),
                    $expiresAt,
                    $portal->getId(),
                    $localAccount->getUsername(),
                    $request->getClientIp()
                );
                $session->set('ResetPasswordToken', $resetPasswordToken);

                $resetUrl = $router->generate('app_security_passwordreset', [
                    'portalId' => $portal->getId(),
                    'token' => $resetPasswordToken->getToken(),
                ], UrlGeneratorInterface::ABSOLUTE_URL);

                // Modern translator (10.5); the account username comes straight from the token
                // (#5429 fix from 10.4: getAccount()->getUsername() threw when the account was not loaded).
                $subject = $symfonyTranslator->trans('mail.password_mail_subject', ['p1' => $portal->getTitle()], 'mail');
                $body = $symfonyTranslator->trans('mail.password_mail_body', [
                    'p1' => $resetPasswordToken->getUsername(),
                    'p2' => $portal->getTitle(),
                    'p3' => $resetUrl,
                    'p4' => '15',
                ], 'mail');

                $mailer->sendRaw(
                    $subject,
                    nl2br($body),
                    RecipientFactory::createFromAccount($localAccount),
                    $portal->getTitle()
                );

                $flashMessage = $symfonyTranslator->trans('login.password_reset_success', [], 'login');
                $this->addFlash('primary', str_replace('<br/>', '', $flashMessage));

                return $this->redirectToRoute('app_login', [
                    'context' => $portal->getId(),
                ]);
            }
        }

        return $this->render('security/request_password_reset.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws NonUniqueResultException
     */
    #[Route(path: '/login/{portalId}/password_reset/{token}')]
    public function passwordReset(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        string $token,
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        ManagerRegistry $managerRegistry
    ): Response {
        $session = $request->getSession();
        if (!$session->has('ResetPasswordToken')) {
            throw $this->createAccessDeniedException();
        }

        /** @var ResetPasswordToken $resetPasswordToken */
        $resetPasswordToken = $session->get('ResetPasswordToken');

        if ($token !== $resetPasswordToken->getToken()) {
            // TODO: Form validation would be a better option
            $session->remove('ResetPasswordToken');
            throw $this->createAccessDeniedException();
        }

        if ($request->getClientIp() !== $resetPasswordToken->getIp()) {
            // TODO: Form validation would be a better option
            $session->remove('ResetPasswordToken');
            throw $this->createAccessDeniedException();
        }

        $now = new DateTime();
        if ($now > $resetPasswordToken->getExpiresAt()) {
            // TODO: Form validation would be a better option
            $session->remove('ResetPasswordToken');
            throw $this->createAccessDeniedException();
        }

        $password = new Password();
        $form = $this->createForm(PasswordChangeType::class, $password);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            // update password
            $localSource = $managerRegistry->getRepository(AuthSourceLocal::class)
                ->findOneBy([
                    'portal' => $resetPasswordToken->getPortalId(),
                    'enabled' => 1,
                ]);
            /** @var Account $localAccount */
            $localAccount = $managerRegistry->getRepository(Account::class)
                ->findOneByCredentials(
                    $resetPasswordToken->getUsername(),
                    $localSource->getPortal(),
                    $localSource
                );

            $localAccount->setPasswordMd5(null);
            $localAccount->setPassword($passwordHasher->hashPassword($localAccount, $password->getPassword()));

            $entityManager->persist($localAccount);
            $entityManager->flush();

            // clean up session to prevent attackers from spoofing
            $session->remove('ResetPasswordToken');

            return $this->redirectToRoute('app_login', [
                'context' => $portal->getId(),
            ]);
        }

        return $this->render('security/password_reset.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route(path: '/login/{portalId}/simultaneous')]
    public function simultaneousLogin(
        #[MapEntity(id: 'portalId')]
        Portal $portal
    ): Response
    {
        return $this->render('security/simultaneous_login.html.twig');
    }
}
