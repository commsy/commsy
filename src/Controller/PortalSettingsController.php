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

use App\Account\AccountManager;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Entity\Account;
use App\Entity\AccountIndex;
use App\Entity\AccountIndexSendMail;
use App\Entity\AccountIndexUser;
use App\Entity\AuthSource;
use App\Entity\AuthSourceGuest;
use App\Entity\AuthSourceLdap;
use App\Entity\AuthSourceLocal;
use App\Entity\AuthSourceOIDC;
use App\Entity\AuthSourceShibboleth;
use App\Entity\License;
use App\Entity\Portal;
use App\Entity\PortalUserAssignWorkspace;
use App\Entity\PortalUserChangeStatus;
use App\Entity\PortalUserEdit;
use App\Entity\RoomCategories;
use App\Entity\Server;
use App\Entity\Terms;
use App\Facade\UserCreatorFacade;
use App\Filter\AccountFilterType;
use App\Form\Model\MailText;
use App\Form\Type\CsvImportType;
use App\Form\Type\Portal\AccessibilityType;
use App\Form\Type\Portal\AccountInactiveType;
use App\Form\Type\Portal\AccountIndexDeleteUserType;
use App\Form\Type\Portal\AccountIndexDetailAssignWorkspaceType;
use App\Form\Type\Portal\AccountIndexDetailChangePasswordType;
use App\Form\Type\Portal\AccountIndexDetailChangeStatusType;
use App\Form\Type\Portal\AccountIndexDetailEditType;
use App\Form\Type\Portal\AccountIndexDetailType;
use App\Form\Type\Portal\AccountIndexPerformUserActionType;
use App\Form\Type\Portal\AccountIndexSendMailType;
use App\Form\Type\Portal\AccountIndexType;
use App\Form\Type\Portal\AuthGuestType;
use App\Form\Type\Portal\AuthLdapType;
use App\Form\Type\Portal\AuthLocalType;
use App\Form\Type\Portal\AuthOidcType;
use App\Form\Type\Portal\AuthShibbolethType;
use App\Form\Type\Portal\AuthWorkspaceMembershipType;
use App\Form\Type\Portal\CommunityRoomsCreationType;
use App\Form\Type\Portal\DataPrivacyType;
use App\Form\Type\Portal\ImpressumType;
use App\Form\Type\Portal\LicenseSortType;
use App\Form\Type\Portal\LicenseType;
use App\Form\Type\Portal\MandatoryAssignmentType;
use App\Form\Type\Portal\NotificationType;
use App\Form\Type\Portal\PortalAnnouncementsType;
use App\Form\Type\Portal\PortalAppearanceType;
use App\Form\Type\Portal\PortalGeneralType;
use App\Form\Type\Portal\PortalhomeType;
use App\Form\Type\Portal\PrivacyType;
use App\Form\Type\Portal\ProjectRoomsCreationType;
use App\Form\Type\Portal\RoomCategoriesType;
use App\Form\Type\Portal\RoomInactiveType;
use App\Form\Type\Portal\ServerAnnouncementsType;
use App\Form\Type\Portal\ServerAppearanceType;
use App\Form\Type\Portal\ServerGeneralType;
use App\Form\Type\Portal\SupportRequestsType;
use App\Form\Type\Portal\SupportType;
use App\Form\Type\Portal\TermsType;
use App\Form\Type\Portal\TimePulsesType;
use App\Form\Type\Portal\TimePulseTemplateType;
use App\Form\Type\TermType;
use App\Account\AccountDeleter;
use App\Mail\Helper\ContactFormHelper;
use App\Model\TimePulseTemplate;
use App\Repository\AccountsRepository;
use App\Repository\LicenseRepository;
use App\Repository\RoomRepository;
use App\Repository\UserRepository;
use App\Room\RoomManager;
use App\Room\RoomType;
use App\Security\Authorization\Voter\ItemVoter;
use App\Security\Authorization\Voter\RootVoter;
use App\Services\CurrentContextResolver;
use App\Services\LegacyEnvironment;
use App\Services\RoomCategoriesService;
use App\Utils\AccountMail;
use App\Utils\RoomService;
use App\Utils\TimePulsesService;
use App\Utils\UserService;
use DateTime;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Exception;
use Knp\Component\Pager\PaginatorInterface;
use Spiriit\Bundle\FormFilterBundle\Filter\FilterBuilderUpdaterInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

class PortalSettingsController extends AbstractController
{
    #[Route(path: '/portal/{portalId}/settings')]
    public function index(int $portalId): RedirectResponse
    {
        return $this->redirectToRoute('app_portalsettings_general', [
            'portalId' => $portalId,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/general')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function general(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response
    {
        $portalForm = $this->createForm(PortalGeneralType::class, $portal);
        $portalForm->handleRequest($request);
        if ($portalForm->isSubmitted() && $portalForm->isValid()) {
            if ('save' === $portalForm->getClickedButton()->getName()) {
                $entityManager->persist($portal);
                $entityManager->flush();
            }

            return $this->redirectToRoute('app_portalsettings_general', [
                'portalId' => $portal->getId(),
                'tab' => 'portal',
            ]);
        }

        $server = $entityManager->getRepository(Server::class)->getServer();
        $serverForm = $this->createForm(ServerGeneralType::class, $server);
        $serverForm->handleRequest($request);
        if ($serverForm->isSubmitted() && $serverForm->isValid()) {
            if ('save' === $serverForm->getClickedButton()->getName()) {
                $entityManager->persist($server);
                $entityManager->flush();
            }

            return $this->redirectToRoute('app_portalsettings_general', [
                'portalId' => $portal->getId(),
                'tab' => 'server',
            ]);
        }

        return $this->render('portal_settings/general.html.twig', [
            'portalForm' => $portalForm,
            'serverForm' => $serverForm,
            'tab' => $request->query->has('tab') ? $request->query->get('tab') : 'portal',
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/appearance')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function appearance(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response
    {
        $portalForm = $this->createForm(PortalAppearanceType::class, $portal);
        $portalForm->handleRequest($request);
        if ($portalForm->isSubmitted() && $portalForm->isValid()) {
            if ('save' === $portalForm->getClickedButton()->getName()) {
                $entityManager->persist($portal);
                $entityManager->flush();

                return $this->redirectToRoute('app_portalsettings_appearance', [
                    'portalId' => $portal->getId(),
                    'tab' => 'portal',
                ]);
            }
        }

        $server = $entityManager->getRepository(Server::class)->getServer();
        $serverForm = $this->createForm(ServerAppearanceType::class, $server);
        if ($this->isGranted(RootVoter::ROOT)) {
            $serverForm->handleRequest($request);
            if ($serverForm->isSubmitted() && $serverForm->isValid()) {
                if ('save' === $serverForm->getClickedButton()->getName()) {
                    $entityManager->persist($server);
                    $entityManager->flush();

                    return $this->redirectToRoute('app_portalsettings_appearance', [
                        'portalId' => $portal->getId(),
                        'tab' => 'server',
                    ]);
                }
            }
        }

        return $this->render('portal_settings/appearance.html.twig', [
            'portalForm' => $portalForm,
            'serverForm' => $serverForm,
            'tab' => $request->query->has('tab') ? $request->query->get('tab') : 'portal',
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/support')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function support(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response
    {
        // support page form
        $supportPageForm = $this->createForm(SupportType::class, $portal);

        $supportPageForm->handleRequest($request);
        if ($supportPageForm->isSubmitted() && $supportPageForm->isValid()) {
            if ('save' === $supportPageForm->getClickedButton()->getName()) {
                $entityManager->persist($portal);
                $entityManager->flush();
            }
        }

        // support requests form
        $supportRequestsForm = $this->createForm(SupportRequestsType::class, $portal);

        $supportRequestsForm->handleRequest($request);
        if ($supportRequestsForm->isSubmitted() && $supportRequestsForm->isValid()) {
            if ('save' === $supportRequestsForm->getClickedButton()->getName()) {
                $entityManager->persist($portal);
                $entityManager->flush();
            }
        }

        return $this->render('portal_settings/support.html.twig', [
            'supportPageForm' => $supportPageForm,
            'supportRequestsForm' => $supportRequestsForm,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/portalhome')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function portalhome(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response
    {
        $form = $this->createForm(PortalhomeType::class, $portal);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ('save' === $form->getClickedButton()->getName()) {
                $entityManager->persist($portal);
                $entityManager->flush();
            }
        }

        return $this->render('portal_settings/portalhome.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/roomcreation')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function roomCreation(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager,
        RoomService $roomService
    ): Response {
        // community rooms creation form
        $templateChoices = array_merge(['No template' => '-1'], $roomService->getAvailableTemplates(RoomType::Community->value));

        $communityRoomsForm = $this->createForm(CommunityRoomsCreationType::class, $portal, [
            'templateChoices' => $templateChoices,
        ]);

        $communityRoomsForm->handleRequest($request);
        if ($communityRoomsForm->isSubmitted() && $communityRoomsForm->isValid()) {
            if ('save' === $communityRoomsForm->getClickedButton()->getName()) {
                $entityManager->persist($portal);
                $entityManager->flush();
            }
        }

        // project rooms creation form
        $templateChoices = array_merge(['No template' => '-1'], $roomService->getAvailableTemplates(RoomType::Project->value));

        $projectRoomsForm = $this->createForm(ProjectRoomsCreationType::class, $portal, [
            'templateChoices' => $templateChoices,
        ]);

        $projectRoomsForm->handleRequest($request);
        if ($projectRoomsForm->isSubmitted() && $projectRoomsForm->isValid()) {
            if ('save' === $projectRoomsForm->getClickedButton()->getName()) {
                $entityManager->persist($portal);
                $entityManager->flush();
            }
        }

        return $this->render('portal_settings/room_creation.html.twig', [
            'communityRoomsForm' => $communityRoomsForm,
            'projectRoomsForm' => $projectRoomsForm,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/roomcategories/{roomCategoryId?}')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function roomCategories(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        ?int $roomCategoryId,
        Request $request,
        RoomCategoriesService $roomCategoriesService,
        EntityManagerInterface $entityManager
    ): Response {
        $editForm = null;
        $portalId = $portal->getId();
        $repository = $entityManager->getRepository(RoomCategories::class);

        if ($roomCategoryId) {
            $roomCategory = $repository->find($roomCategoryId);
        } else {
            $roomCategory = new RoomCategories();
            $roomCategory->setContextId($portalId);
        }

        $editForm = $this->createForm(RoomCategoriesType::class, $roomCategory);

        $editForm->handleRequest($request);
        if ($editForm->isSubmitted() && $editForm->isValid()) {
            $clickedButtonName = $editForm->getClickedButton()->getName();

            if ('new' === $clickedButtonName || 'update' === $clickedButtonName) {
                $entityManager->persist($roomCategory);
                $entityManager->flush();
            } else {
                if ('delete' === $clickedButtonName) {
                    $roomCategoriesService->removeRoomCategory($roomCategory);
                    $entityManager->flush();
                }
            }

            return $this->redirectToRoute('app_portalsettings_roomcategories', [
                'portalId' => $portal->getId(),
            ]);
        }

        $roomCategories = $repository->findBy([
            'context_id' => $portalId,
        ]);

        // ensure that room categories aren't mandatory if there currently aren't any room categories
        if (empty($roomCategories)) {
            $portal->setTagMandatory(false);
            $entityManager->persist($portal);
            $entityManager->flush();
        }

        // mandatory links form
        $linkForm = $this->createForm(MandatoryAssignmentType::class, $portal);

        $linkForm->handleRequest($request);
        if ($linkForm->isSubmitted() && $linkForm->isValid()) {
            if ('save' === $linkForm->getClickedButton()->getName()) {
                $entityManager->persist($portal);
                $entityManager->flush();
            }
        }

        return $this->render('portal_settings/room_categories.html.twig', [
            'editForm' => $editForm,
            'linkForm' => $linkForm,
            'portal' => $portal,
            'roomCategoryId' => $roomCategoryId,
            'roomCategories' => $roomCategories,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/auth/ldap')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function authLdap(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        /*
         * Try to find an existing shibboleth auth source or create an empty one. We assume
         * that there is only one auth source per type.
         */
        $authSources = $portal->getAuthSources();

        /** @var AuthSourceShibboleth $ldapSource */
        $ldapSource = $authSources->filter(fn (AuthSource $authSource) => $authSource instanceof AuthSourceLdap)->first();

        if (false === $ldapSource) {
            // TODO: This could be moved to a creational pattern
            $ldapSource = new AuthSourceLdap();
            $ldapSource->setPortal($portal);
        }

        $ldapForm = $this->createForm(AuthLdapType::class, $ldapSource);
        $ldapForm->handleRequest($request);

        if ($ldapForm->isSubmitted() && $ldapForm->isValid()) {
            // handle switch to other auth types
            $clickedButtonName = $ldapForm->getClickedButton()->getName();
            if ('type' === $clickedButtonName) {
                $typeSwitch = $ldapForm->get('typeChoice')->getData();

                return $this->generateRedirectForAuthType($typeSwitch, $portal);
            }

            if ('save' === $clickedButtonName) {
                if ($ldapSource->isDefault()) {
                    $authSources->map(function (AuthSource $authSource) use ($entityManager) {
                        $authSource->setDefault(false);
                        $entityManager->persist($authSource);
                    });
                    $ldapSource->setDefault(true);
                }

                $entityManager->persist($ldapSource);
                $entityManager->flush();
            }
        }

        return $this->render('portal_settings/auth_ldap.html.twig', [
            'form' => $ldapForm,
            'portal' => $portal,
            'authSource' => $ldapSource,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/auth/local')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function authLocal(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        /*
         * Try to find an existing local auth source or create an empty one. We assume
         * that there is only one auth source per type.
         */
        $authSources = $portal->getAuthSources();

        /** @var AuthSourceLocal $localSource */
        $localSource = $authSources->filter(fn (AuthSource $authSource) => $authSource instanceof AuthSourceLocal)->first();

        if (false === $localSource) {
            // TODO: This could be moved to a creational pattern
            $localSource = new AuthSourceLocal();
            $localSource->setPortal($portal);
        }

        $localSource->setPortal($portal);
        $localForm = $this->createForm(AuthLocalType::class, $localSource);
        $localForm->handleRequest($request);

        if ($localForm->isSubmitted() && $localForm->isValid()) {
            // handle switch to other auth types
            $clickedButtonName = $localForm->getClickedButton()->getName();
            if ('type' === $clickedButtonName) {
                $typeSwitch = $localForm->get('typeChoice')->getData();

                return $this->generateRedirectForAuthType($typeSwitch, $portal);
            }

            if ('save' === $clickedButtonName) {
                if ($localSource->isDefault()) {
                    $authSources->map(function (AuthSource $authSource) use ($entityManager) {
                        $authSource->setDefault(false);
                        $entityManager->persist($authSource);
                    });
                    $localSource->setDefault(true);
                }

                $entityManager->persist($localSource);
                $entityManager->flush();
            }
        }

        return $this->render('portal_settings/auth_local.html.twig', [
            'form' => $localForm,
            'portal' => $portal,
            'authSource' => $localSource,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/auth/workspacemembership')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function authWorkspaceMembership(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        ManagerRegistry $doctrine,
        Request $request
    ): Response {
        $form = $this->createForm(AuthWorkspaceMembershipType::class, $portal);

        $form->handleRequest($request);
        if ($form->isSubmitted()) {
            if ($form->isValid()) {
                $doctrine->getManager()->flush();
            } else {
                $doctrine->getManager()->refresh($portal);
            }
        }

        return $this->render('portal_settings/auth_workspace_membership.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/csvimport')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function csvImport(
        Request $request,
        UserCreatorFacade $userCreator,
        #[MapEntity(id: 'portalId')]
        Portal $portal
    ): Response {
        $importForm = $this->createForm(CsvImportType::class, [], [
            'portal' => $portal,
        ]);

        $importForm->handleRequest($request);
        if ($importForm->isSubmitted() && $importForm->isValid()) {
            /** @var ArrayCollection $datasets */
            $datasets = $importForm->get('csv')->getData();

            /** @var AuthSource $authSource */
            $authSource = $importForm->get('auth_sources')->getData();

            foreach ($datasets as $dataset) {
                $userCreator->createFromCsvDataset($authSource, $dataset);
            }

            $this->addFlash('notice', 'Import completed successfully.');
        }

        return $this->render('portal_settings/csv_import.html.twig', [
            'form' => $importForm,
            'portal' => $portal,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/auth/guest')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function authGuest(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        /*
         * Try to find an existing shibboleth auth source or create an empty one. We assume
         * that there is only one auth source per type.
         */
        $authSources = $portal->getAuthSources();

        /** @var AuthSourceGuest $guestSource */
        $guestSource = $authSources->filter(fn (AuthSource $authSource) => $authSource instanceof AuthSourceGuest)->first();

        if (false === $guestSource) {
            // TODO: This could be moved to a creational pattern
            $guestSource = new AuthSourceGuest();
            $guestSource->setPortal($portal);
        }

        $authGuestForm = $this->createForm(AuthGuestType::class, $guestSource);
        $authGuestForm->handleRequest($request);

        if ($authGuestForm->isSubmitted() && $authGuestForm->isValid()) {
            // handle switch to other auth types
            $clickedButtonName = $authGuestForm->getClickedButton()->getName();
            if ('type' === $clickedButtonName) {
                $typeSwitch = $authGuestForm->get('typeChoice')->getData();

                return $this->generateRedirectForAuthType($typeSwitch, $portal);
            }

            if ('save' === $clickedButtonName) {
                if ($guestSource->isDefault()) {
                    $authSources->map(function (AuthSource $authSource) use ($entityManager) {
                        $authSource->setDefault(false);
                        $entityManager->persist($authSource);
                    });
                    $guestSource->setDefault(true);
                }

                $entityManager->persist($guestSource);
                $entityManager->flush();
            }
        }

        return $this->render('portal_settings/auth_guest.html.twig', [
            'form' => $authGuestForm,
            'portal' => $portal,
            'authSource' => $guestSource,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/auth/shib')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function authShibboleth(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        /*
         * Try to find an existing shibboleth auth source or create an empty one. We assume
         * that there is only one auth source per type.
         */
        $authSources = $portal->getAuthSources();

        /** @var AuthSourceShibboleth $shibSource */
        $shibSource = $authSources->filter(fn (AuthSource $authSource) => $authSource instanceof AuthSourceShibboleth)->first();

        if (false === $shibSource) {
            // TODO: This could be moved to a creational pattern
            $shibSource = new AuthSourceShibboleth();
            $shibSource->setPortal($portal);
        }

        $authShibbolethForm = $this->createForm(AuthShibbolethType::class, $shibSource);
        $authShibbolethForm->handleRequest($request);

        if ($authShibbolethForm->isSubmitted() && $authShibbolethForm->isValid()) {
            // handle switch to other auth types
            $clickedButtonName = $authShibbolethForm->getClickedButton()->getName();
            if ('type' === $clickedButtonName) {
                $typeSwitch = $authShibbolethForm->get('typeChoice')->getData();

                return $this->generateRedirectForAuthType($typeSwitch, $portal);
            }

            if ('save' === $clickedButtonName) {
                if ($shibSource->isDefault()) {
                    $authSources->map(function (AuthSource $authSource) use ($entityManager) {
                        $authSource->setDefault(false);
                        $entityManager->persist($authSource);
                    });
                    $shibSource->setDefault(true);
                }
                /** @var AuthSourceShibboleth $formData */
                $formData = $authShibbolethForm->getData();
                $shibSource->setIdentityProviders($formData->getIdentityProviders());

                $entityManager->persist($shibSource);
                $entityManager->flush();
            }
        }

        return $this->render('portal_settings/auth_shibboleth.html.twig', [
            'form' => $authShibbolethForm,
            'portal' => $portal,
            'authSource' => $shibSource,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/auth/oidc')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function authOidc(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        /*
         * Try to find an existing shibboleth auth source or create an empty one. We assume
         * that there is only one auth source per type.
         */
        $authSources = $portal->getAuthSources();

        /** @var AuthSourceOIDC $shibSource */
        $oidcSource = $authSources->filter(fn (AuthSource $authSource) => $authSource instanceof AuthSourceOIDC)->first();

        if (false === $oidcSource) {
            // TODO: This could be moved to a creational pattern
            $oidcSource = new AuthSourceOIDC();
            $oidcSource->setPortal($portal);
        }

        $authOidcForm = $this->createForm(AuthOidcType::class, $oidcSource);
        $authOidcForm->handleRequest($request);

        if ($authOidcForm->isSubmitted() && $authOidcForm->isValid()) {
            // handle switch to other auth types
            $clickedButtonName = $authOidcForm->getClickedButton()->getName();
            if ('type' === $clickedButtonName) {
                $typeSwitch = $authOidcForm->get('typeChoice')->getData();

                return $this->generateRedirectForAuthType($typeSwitch, $portal);
            }

            if ('save' === $clickedButtonName) {
                if ($oidcSource->isDefault()) {
                    $authSources->map(function (AuthSource $authSource) use ($entityManager) {
                        $authSource->setDefault(false);
                        $entityManager->persist($authSource);
                    });
                    $oidcSource->setDefault(true);
                }

                $entityManager->persist($oidcSource);
                $entityManager->flush();
            }
        }

        return $this->render('portal_settings/auth_oidc.html.twig', [
            'form' => $authOidcForm,
            'portal' => $portal,
            'authSource' => $oidcSource,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/mailtexts')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function mailtexts(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
    ): Response {
        $mailText = new MailText();

        return $this->render('portal_settings/mailtexts.html.twig', [
            'mailText' => $mailText,
            'portal' => $portal,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/notifications')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function notifications(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response
    {
        $form = $this->createForm(NotificationType::class, $portal);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ('save' === $form->getClickedButton()->getName()) {
                $entityManager->persist($portal);
                $entityManager->flush();
            }
        }

        return $this->render('portal_settings/notifications.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/licenses/{licenseId?}')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function licenses(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        ?int $licenseId,
        Request $request,
        LegacyEnvironment $environment,
        LicenseRepository $licenseRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $portalId = $portal->getId();

        $license = new License();
        if ($licenseId) {
            $license = $licenseRepository->findOneById($licenseId);
            $license->setTitle(html_entity_decode((string) $license->getTitle()));
        }

        $licenseForm = $this->createForm(LicenseType::class, $license);

        // determine title
        $pageTitle = '';
        if ($licenseForm->has('new')) {
            $pageTitle = 'Create new license';
        } elseif ($licenseForm->has('update')) {
            $pageTitle = 'Edit license';
        }

        // handle new/edit form
        $licenseForm->handleRequest($request);
        if ($licenseForm->isSubmitted() && $licenseForm->isValid()) {
            if (!$licenseForm->has('cancel') || !$licenseForm->get('cancel')->isClicked()) {
                $license->setContextId($portalId);

                if (!$license->getPosition()) {
                    $position = 0;
                    $highestPosition = $licenseRepository->findHighestPosition($portalId);

                    if ($highestPosition) {
                        $highestPosition = $highestPosition[0];
                        $position = $highestPosition['position'] + 1;
                    }

                    $license->setPosition($position);
                }

                $entityManager->persist($license);
                $entityManager->flush();
            }

            return $this->redirectToRoute('app_portalsettings_licenses', [
                'portalId' => $portalId,
            ]);
        }

        // sort form
        $sortForm = $this->createForm(LicenseSortType::class, null, [
            'portalId' => $portalId,
        ]);
        $sortForm->handleRequest($request);

        if ($sortForm->isSubmitted() && $sortForm->isValid()) {
            $data = $sortForm->getData();

            /** @var ArrayCollection $delete */
            $delete = $data['license'];
            if (!$delete->isEmpty()) {
                $legacyEnvironment = $environment->getEnvironment();

                $materialManager = $legacyEnvironment->getMaterialManager();
                $materialManager->unsetLicenses($delete->get(0));

                $entityManager->remove($delete->get(0));
                $entityManager->flush();
            }

            $structure = $data['structure'];
            if ($structure) {
                $structure = json_decode((string) $structure, true, 512, JSON_THROW_ON_ERROR);

                // update position
                $licenseRepository->updatePositions($structure, $portalId);
            }

            return $this->redirectToRoute('app_portalsettings_licenses', [
                'portalId' => $portalId,
            ]);
        }

        return $this->render('portal_settings/licenses.html.twig', [
            'licenseForm' => $licenseForm,
            'licenseSortForm' => $sortForm,
            'portalId' => $portalId,
            'pageTitle' => $pageTitle,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/privacy')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function privacy(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response
    {
        $form = $this->createForm(PrivacyType::class, $portal);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ('save' === $form->getClickedButton()->getName()) {
                $entityManager->persist($portal);
                $entityManager->flush();
            }
        }

        return $this->render('portal_settings/privacy.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/inactive')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function inactive(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager,
        AccountManager $accountManager,
        RoomManager $roomManager
    ): Response {
        $accountInactiveForm = $this->createForm(AccountInactiveType::class, $portal);
        $accountInactiveForm->handleRequest($request);
        if ($accountInactiveForm->isSubmitted() && $accountInactiveForm->isValid()) {
            // Reset all account if the feature has been disabled
            if (!$portal->isClearInactiveAccountsFeatureEnabled()) {
                $accountManager->resetInactivityToPreviousNonNotificationState($portal);
            }

            $entityManager->persist($portal);
            $entityManager->flush();

            return $this->redirectToRoute('app_portalsettings_inactive', [
                'portalId' => $portal->getId(),
                'tab' => 'inactiveAccounts',
            ]);
        }

        $roomInactiveForm = $this->createForm(RoomInactiveType::class, $portal, []);
        $roomInactiveForm->handleRequest($request);
        if ($roomInactiveForm->isSubmitted() && $roomInactiveForm->isValid()) {
            if (!$portal->isClearInactiveRoomsFeatureEnabled()) {
                $roomManager->resetInactivityToPreviousNonNotificationState($portal);
            }

            $entityManager->persist($portal);
            $entityManager->flush();

            return $this->redirectToRoute('app_portalsettings_inactive', [
                'portalId' => $portal->getId(),
                'tab' => 'inactiveRooms',
            ]);
        }

        return $this->render('portal_settings/inactive.html.twig', [
            'inactiveAccountsForm' => $accountInactiveForm,
            'inactiveRoomsForm' => $roomInactiveForm,
            'tab' => $request->query->has('tab') ? $request->query->get('tab') : 'inactive',
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/timepulses/{timePulseTemplateId?}')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function timePulses(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        ?int $timePulseTemplateId,
        Request $request,
        TimePulsesService $timePulsesService,
        EntityManagerInterface $entityManager
    ): Response {
        // time pulses options form
        $optionsForm = $this->createForm(TimePulsesType::class, $portal);

        $optionsForm->handleRequest($request);
        if ($optionsForm->isSubmitted() && $optionsForm->isValid()) {
            if ('save' === $optionsForm->getClickedButton()->getName()) {
                $entityManager->persist($portal);
                $entityManager->flush();
                $timePulsesService->updateTimePulseLabels($portal);
            }
        }

        // time pulses templates form
        $timePulseTemplates = $timePulsesService->getTimePulseTemplates($portal);

        // NOTE: the TimePulseTemplate data objects used here will be transformed again by
        // TimePulesesService->updateTimePulseTemplate() and stored in an array in the extras
        // column of the `portal` database table (with key 'TIME_TEXT_ARRAY')
        if (isset($timePulseTemplateId)) {
            $timePulseTemplate = $timePulsesService->getTimePulseTemplate($portal, $timePulseTemplateId);
            if (!$timePulseTemplate) {
                throw new Exception('could not find time pulse template with ID '.$timePulseTemplateId);
            }
        } else {
            $timePulseTemplate = new TimePulseTemplate();
            $timePulseTemplate->setContextId($portal->getId());
            if (0 === count($timePulseTemplates)) {
                // NOTE: if defined, the id property of the TimePulseTemplate data object will
                // get used as the item's index in the 'TIME_TEXT_ARRAY'; for the first array
                // item, we explicitly set the id to 1 since the legacy code (which processes
                // the 'TIME_TEXT_ARRAY' items) requires 1-based array indexes
                $timePulseTemplate->setId(1);
            }
        }

        $editForm = $this->createForm(TimePulseTemplateType::class, $timePulseTemplate);

        $editForm->handleRequest($request);
        if ($editForm->isSubmitted() && $editForm->isValid()) {
            $clickedButtonName = $editForm->getClickedButton()->getName();

            if ('new' === $clickedButtonName || 'update' === $clickedButtonName) {
                $timePulsesService->updateTimePulseTemplate($portal, $timePulseTemplate);
            } else {
                if ('delete' === $clickedButtonName) {
                    $timePulsesService->removeTimePulseTemplate($portal, $timePulseTemplateId);
                }
            }

            if ('new' === $clickedButtonName || 'update' === $clickedButtonName || 'delete' === $clickedButtonName) {
                $entityManager->persist($portal);
                $entityManager->flush();
                $timePulsesService->updateTimePulseLabels($portal);
            }

            return $this->redirectToRoute('app_portalsettings_timepulses', [
                'portalId' => $portal->getId(),
            ]);
        }

        return $this->render('portal_settings/time_pulses.html.twig', [
            'optionsForm' => $optionsForm,
            'editForm' => $editForm,
            'portal' => $portal,
            'timePulseTemplateId' => $timePulseTemplateId,
            'timePulseTemplates' => $timePulseTemplates,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/announcements')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function announcements(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response
    {
        $portalForm = $this->createForm(PortalAnnouncementsType::class, $portal);
        $portalForm->handleRequest($request);
        if ($portalForm->isSubmitted() && $portalForm->isValid()) {
            $entityManager->persist($portal);
            $entityManager->flush();

            return $this->redirectToRoute('app_portalsettings_announcements', [
                'portalId' => $portal->getId(),
                'tab' => 'portal',
            ]);
        }

        $server = $entityManager->getRepository(Server::class)->getServer();
        $serverForm = $this->createForm(ServerAnnouncementsType::class, $server);
        if ($this->isGranted(RootVoter::ROOT)) {
            $serverForm->handleRequest($request);
            if ($serverForm->isSubmitted() && $serverForm->isValid()) {
                $entityManager->persist($server);
                $entityManager->flush();

                return $this->redirectToRoute('app_portalsettings_announcements', [
                    'portalId' => $portal->getId(),
                    'tab' => 'server',
                ]);
            }
        }

        return $this->render('portal_settings/announcements.html.twig', [
            'portalForm' => $portalForm,
            'serverForm' => $serverForm,
            'tab' => $request->query->has('tab') ? $request->query->get('tab') : 'portal',
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/contents')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function contents(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response
    {
        $termsForm = $this->createForm(TermsType::class, $portal);
        $termsForm->handleRequest($request);
        if ($termsForm->isSubmitted() && $termsForm->isValid()) {
            if ('save' === $termsForm->getClickedButton()->getName()) {
                $portal->setAGBChangeDate(new DateTime());
                $entityManager->persist($portal);
                $entityManager->flush();

                return $this->redirectToRoute('app_portalsettings_contents', [
                    'portalId' => $portal->getId(),
                    'tab' => 'tou',
                ]);
            }
        }

        $server = $entityManager->getRepository(Server::class)->getServer();
        $dataPrivacyForm = $this->createForm(DataPrivacyType::class, $server);
        $impressumForm = $this->createForm(ImpressumType::class, $server);
        $accessibilityForm = $this->createForm(AccessibilityType::class, $server);
        if ($this->isGranted(RootVoter::ROOT)) {
            $dataPrivacyForm->handleRequest($request);
            if ($dataPrivacyForm->isSubmitted() && $dataPrivacyForm->isValid()) {
                if ('save' === $dataPrivacyForm->getClickedButton()->getName()) {
                    $entityManager->persist($server);
                    $entityManager->flush();

                    return $this->redirectToRoute('app_portalsettings_contents', [
                        'portalId' => $portal->getId(),
                        'tab' => 'data_privacy',
                    ]);
                }
            }

            $impressumForm->handleRequest($request);
            if ($impressumForm->isSubmitted() && $impressumForm->isValid()) {
                if ('save' === $impressumForm->getClickedButton()->getName()) {
                    $entityManager->persist($server);
                    $entityManager->flush();

                    return $this->redirectToRoute('app_portalsettings_contents', [
                        'portalId' => $portal->getId(),
                        'tab' => 'impressum',
                    ]);
                }
            }

            $accessibilityForm->handleRequest($request);
            if ($accessibilityForm->isSubmitted() && $accessibilityForm->isValid()) {
                if ('save' === $accessibilityForm->getClickedButton()->getName()) {
                    $entityManager->persist($server);
                    $entityManager->flush();

                    return $this->redirectToRoute('app_portalsettings_contents', [
                        'portalId' => $portal->getId(),
                        'tab' => 'accessibility',
                    ]);
                }
            }
        }

        return $this->render('portal_settings/contents.html.twig', [
            'termsForm' => $termsForm,
            'dataPrivacyForm' => $dataPrivacyForm,
            'impressumForm' => $impressumForm,
            'accessibilityForm' => $accessibilityForm,
            'portal' => $portal,
            'tab' => $request->query->has('tab') ? $request->query->get('tab') : 'portal',
        ]);
    }

    /**
     * Handles portal terms templates for use inside rooms.
     */
    #[Route(path: '/portal/{portalId}/settings/contents/roomTermsTemplates/{termId}')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function roomTermsTemplates(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        LegacyEnvironment $environment,
        CurrentContextResolver $currentContextResolver,
        ManagerRegistry $managerRegistry,
        ?int $termId = null
    ): Response {
        $legacyEnvironment = $environment->getEnvironment();

        $em = $managerRegistry->getManager();
        $repository = $em->getRepository(Terms::class);

        if ($termId) {
            /** @noinspection PhpUndefinedMethodInspection */
            $term = $repository->findOneById($termId);

            // A terms template is not a user, so there is no ITEM_EDIT rule to
            // ask — but PORTAL_MODERATOR still says nothing about which portal
            // this template belongs to.
            if (!$term instanceof Terms || (int) $term->getContextId() !== $portal->getId()) {
                throw $this->createNotFoundException(
                    sprintf('Terms template %d is not a template of portal %d', $termId, $portal->getId())
                );
            }
        } else {
            $term = new Terms();
            $term->setContextId($portal->getId());
        }

        $form = $this->createForm(TermType::class, $term, []);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            // tells Doctrine you want to (eventually) save the Product (no queries yet)
            if ('delete' == $form->getClickedButton()->getName()) {
                $em->remove($term);
                $em->flush();
            } else {
                $em->persist($term);
            }

            // actually executes the queries (i.e. the INSERT query)
            $em->flush();

            return $this->redirectToRoute('app_portalsettings_roomtermstemplates', [
                'portalId' => $portal->getId(),
            ]);
        }

        /** @noinspection PhpUndefinedMethodInspection */
        $terms = $repository->findByContextId($portal->getId());

        return $this->render('portal_settings/room_terms_templates.html.twig', [
            'form' => $form,
            'portalId' => $portal->getId(),
            'terms' => $terms,
            'termId' => $termId,
            'item' => $currentContextResolver->getPortalItem(),
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/accountindex/{userId}/deleteUser')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    #[IsGranted(ItemVoter::EDIT, subject: 'userId')]
    public function accountIndexDeleteUser(
        $portalId,
        $userId,
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        UserService $userService,
        AccountManager $accountManager,
        AccountDeleter $accountDeleter,
        AuditLogger $auditLogger,
        Request $request
    ): Response {
        $IdsMailRecipients = [];
        $user = $userService->getUser($userId);

        $formOptions = [
            'user' => $user,
            'portal' => $portal,
        ];

        $form = $this->createForm(AccountIndexDeleteUserType::class, $formOptions);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            if ($form->get('execute')->isClicked()) {
                $IdsMailRecipients[] = $userId;
                $user = $userService->getUser($userId);
                $account = $accountManager->getAccount($user, $portal->getId());
                if ($account) {
                    $auditLogger->recordAccountEvent(AuditEvent::AccountDeleted, $portal, $account);
                    $accountDeleter->dispatch($account);
                }

                $this->addFlash('deleteSuccess', true);

                return $this->redirectToRoute('app_portalsettings_accountindexsendmail', [
                    'portalId' => $portalId,
                    'recipients' => implode(', ', $IdsMailRecipients),
                    'action' => 'user-delete',
                ]);
            } else {
                if ($form->get('cancel')->isClicked()) {
                    return $this->redirectToRoute('app_portalsettings_accountindex', [
                        'portalId' => $portalId,
                    ]);
                }
            }
        }

        return $this->render('portal_settings/account_index_delete_user.html.twig', [
            'form' => $form,
            'portalId' => $portalId,
            'userId' => $userId,
            'user' => $user,
            'portal' => $portal,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/accountindex/{userIds}/performUserAction/{action}')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function accountIndexPerformUser(
        $portalId,
        $userIds,
        $action,
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        UserService $userService,
        Request $request,
        AccountManager $accountManager,
        AccountDeleter $accountDeleter,
        AuditLogger $auditLogger
    ): Response {
        // A list route cannot express its subjects as an IsGranted attribute,
        // so every id is checked here before anything reads it. Split on the
        // bare comma: the ids are cast to int anyway, and a permissive split
        // cannot let one slip past the guard.
        foreach (explode(',', (string) $userIds) as $subjectId) {
            $this->denyAccessUnlessGranted(ItemVoter::EDIT, (int) $subjectId);
        }

        $users = [];
        $userNames = [];

        foreach (explode(', ', (string) $userIds) as $userId) {
            $user = $userService->getUser($userId);
            $users[] = $user;
            $userNames[] = $user->getFullName();
        }

        $formOptions = [
            'action' => $action,
            'users' => $users,
            'portal' => $portal,
        ];

        $form = $this->createForm(AccountIndexPerformUserActionType::class, $formOptions);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            if ($form->get('execute')->isClicked()) {
                $IdsMailRecipients = [];
                switch ($action) {
                    case 'user-delete':
                        foreach (explode(',', (string) $userIds) as $userId) {
                            $user = $userService->getUser($userId);
                            $account = $accountManager->getAccount($user, $portal->getId());
                            if ($account) {
                                $auditLogger->recordAccountEvent(AuditEvent::AccountDeleted, $portal, $account);
                                $accountDeleter->dispatch($account);
                            }
                            $IdsMailRecipients[] = $userId;
                        }
                        $this->addFlash('deleteSuccess', true);
                        break;
                    case 'user-block':
                        foreach (explode(',', (string) $userIds) as $userId) {
                            $user = $userService->getUser($userId);
                            $previousStatus = self::auditStatusName((int) $user->getStatus());
                            $user->reject();

                            $account = $accountManager->getAccount($user, $portal->getId());
                            $accountManager->lock($account);

                            $user->save();
                            $this->recordStatusChange($auditLogger, $portal, $account, $previousStatus, 'close');
                            $IdsMailRecipients[] = $userId;
                        }

                        $this->addFlash('performedSuccessfully', true);
                        break;
                    case 'user-confirm':
                        foreach (explode(',', (string) $userIds) as $userId) {
                            $user = $userService->getUser($userId);
                            $previousStatus = self::auditStatusName((int) $user->getStatus());
                            $user->makeUser();

                            $account = $accountManager->getAccount($user, $portal->getId());
                            $accountManager->unlock($account);

                            $user->save();
                            $this->recordStatusChange($auditLogger, $portal, $account, $previousStatus, 'user');
                            $IdsMailRecipients[] = $userId;
                        }

                        $this->addFlash('performedSuccessfully', true);
                        break;
                    case 'user-status-reading-user':
                        foreach (explode(',', (string) $userIds) as $userId) {
                            $user = $userService->getUser($userId);
                            $previousStatus = self::auditStatusName((int) $user->getStatus());
                            $user->setStatus(4);

                            $account = $accountManager->getAccount($user, $portal->getId());
                            $accountManager->unlock($account);

                            $user->save();
                            $this->recordStatusChange($auditLogger, $portal, $account, $previousStatus, 'reading-user');
                            $IdsMailRecipients[] = $userId;
                        }

                        $this->addFlash('performedSuccessfully', true);
                        break;
                    case 'user-status-user':
                        foreach (explode(',', (string) $userIds) as $userId) {
                            $user = $userService->getUser($userId);
                            $previousStatus = self::auditStatusName((int) $user->getStatus());
                            $user->makeUser();
                            $user->setStatus(2);

                            $account = $accountManager->getAccount($user, $portal->getId());
                            $accountManager->unlock($account);

                            $user->save();
                            $this->recordStatusChange($auditLogger, $portal, $account, $previousStatus, 'user');
                            $IdsMailRecipients[] = $userId;
                        }

                        $this->addFlash('performedSuccessfully', true);
                        break;
                    case 'user-status-moderator':
                        foreach (explode(',', (string) $userIds) as $userId) {
                            $user = $userService->getUser($userId);
                            $previousStatus = self::auditStatusName((int) $user->getStatus());
                            $user->makeModerator();
                            $user->setStatus(3);

                            $account = $accountManager->getAccount($user, $portal->getId());
                            $accountManager->unlock($account);

                            $user->save();
                            $this->recordStatusChange($auditLogger, $portal, $account, $previousStatus, 'moderator');
                            $IdsMailRecipients[] = $userId;
                        }

                        $this->addFlash('performedSuccessfully', true);
                        break;
                    case 'user-contact':
                        foreach (explode(',', (string) $userIds) as $userId) {
                            $user = $userService->getUser($userId);
                            $user->makeContactPerson();

                            $account = $accountManager->getAccount($user, $portal->getId());
                            $accountManager->unlock($account);

                            $user->save();
                            $IdsMailRecipients[] = $userId;
                        }

                        $this->addFlash('performedSuccessfully', true);
                        break;
                    case 'user-contact-remove':
                        foreach (explode(',', (string) $userIds) as $userId) {
                            $user = $userService->getUser($userId);
                            $user->makeNoContactPerson();

                            $user->save();
                            $IdsMailRecipients[] = $userId;
                        }

                        $this->addFlash('performedSuccessfully', true);
                        break;
                    default:
                        // $user->delete();
                        // $user->save();
                        $this->addFlash('deleteSuccess', true);
                        $action = 'user-delete';
                }

                return $this->redirectToRoute('app_portalsettings_accountindexsendmail', [
                    'portalId' => $portalId,
                    'recipients' => implode(', ', $IdsMailRecipients),
                    'action' => $action,
                ]);
            } else {
                if ($form->get('cancel')->isClicked()) {
                    return $this->redirectToRoute('app_portalsettings_accountindex', [
                        'portalId' => $portalId,
                    ]);
                }
            }
        }

        return $this->render('portal_settings/account_index_perform_user.html.twig', [
            'form' => $form,
            'portalId' => $portalId,
            'users' => implode(', ', $userNames),
            'action' => $action,
            'portal' => $portal,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/accountindex')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function accountIndex(
        $portalId,
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        UserService $userService,
        Request $request,
        PaginatorInterface $paginator,
        AccountsRepository $accountsRepository,
        UserRepository $userRepository,
        FilterBuilderUpdaterInterface $filterBuilderUpdater
    ): Response {
        $queryBuilder = $accountsRepository->createQueryBuilder('a')
            ->select('a')
            ->andWhere('a.portal = :portal')
            ->setParameter('portal', $portal);

        $filterForm = $this->createForm(AccountFilterType::class, null, [
            'portalId' => $portal->getId(),
        ]);

        if ($request->query->has($filterForm->getName())) {
            $filterForm->submit($request->query->all($filterForm->getName()));

            $filterBuilderUpdater->addFilterConditions($filterForm, $queryBuilder);
        }

        $pagination = $paginator->paginate(
            $queryBuilder,
            $request->query->getInt('page', 1),
            $request->query->getInt('limit', 20)
        );

        $portalUsersForAccounts = array_filter(array_map(fn(Account $account) =>
            $userRepository->findPortalUser($account), iterator_to_array($pagination)));

        $accountIndex = new AccountIndex();
        $accountIndexUserIds = [];
        foreach ($pagination as $key => $singleUser) {
            $singleUser = array_key_exists($key, $portalUsersForAccounts) ? $portalUsersForAccounts[$key] : null;
            if ($singleUser) {
                $accountIndexUserIds[$singleUser->getItemID()] = false;
            }
        }
        $accountIndex->setIds($accountIndexUserIds);

        $form = $this->createForm(AccountIndexType::class, $accountIndex);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($form->get('execute')->isClicked()) {
                $userIdsForAction = array_keys(array_filter($accountIndex->getIds(), fn ($key) => $key));

                // The selection is form data, i.e. client input just like a
                // route parameter. Checked before the switch so the cases that
                // write directly (4, 13, 15) and those that hand the ids on to
                // another route are both covered.
                foreach ($userIdsForAction as $subjectId) {
                    $this->denyAccessUnlessGranted(ItemVoter::EDIT, (int) $subjectId);
                }

                switch ($accountIndex->getIndexViewAction()) {
                    case 1: // user-delete
                        return $this->redirectToRoute('app_portalsettings_accountindexperformuser', [
                            'portalId' => $portalId,
                            'userIds' => implode(', ', $userIdsForAction),
                            'action' => 'user-delete',
                        ]);
                    case 2: // user-block
                        return $this->redirectToRoute('app_portalsettings_accountindexperformuser', [
                            'portalId' => $portalId,
                            'userIds' => implode(', ', $userIdsForAction),
                            'action' => 'user-block',
                        ]);

                    case 3: // user-confirm
                        return $this->redirectToRoute('app_portalsettings_accountindexperformuser', [
                            'portalId' => $portalId,
                            'userIds' => implode(', ', $userIdsForAction),
                            'action' => 'user-confirm',
                        ]);

                    case 4: // change user mail the next time he/she logs in
                        foreach ($userIdsForAction as $id) {
                            $user = $userService->getUser($id);
                            $user->setHasToChangeEmail();
                            $user->save();
                        }
                        break;
                    case 'user-status-reading-user':
                        return $this->redirectToRoute('app_portalsettings_accountindexperformuser', [
                            'portalId' => $portalId,
                            'userIds' => implode(', ', $userIdsForAction),
                            'action' => 'user-status-reading-user',
                        ]);

                    case 5: // 'user-status-user
                        return $this->redirectToRoute('app_portalsettings_accountindexperformuser', [
                            'portalId' => $portalId,
                            'userIds' => implode(', ', $userIdsForAction),
                            'action' => 'user-status-user',
                        ]);

                    case 6: // user-status-moderator
                        return $this->redirectToRoute('app_portalsettings_accountindexperformuser', [
                            'portalId' => $portalId,
                            'userIds' => implode(', ', $userIdsForAction),
                            'action' => 'user-status-moderator',
                        ]);
                    case 7: // user-contact
                        return $this->redirectToRoute('app_portalsettings_accountindexperformuser', [
                            'portalId' => $portalId,
                            'userIds' => implode(', ', $userIdsForAction),
                            'action' => 'user-contact',
                        ]);
                    case 8: // user-contact-remove
                        return $this->redirectToRoute('app_portalsettings_accountindexperformuser', [
                            'portalId' => $portalId,
                            'userIds' => implode(', ', $userIdsForAction),
                            'action' => 'user-contact-remove',
                        ]);
                    case 9: // send mail
                        return $this->redirectToRoute('app_portalsettings_accountindexsendmail', [
                            'portalId' => $portalId,
                            'recipients' => implode(', ', $userIdsForAction),
                        ]);
                    case 13: // hide mail everywhere
                        foreach ($userIdsForAction as $id) {
                            $user = $userService->getUser($id);
                            $user->setEmailNotVisible();
                            $user->save();
                            $allRelatedUsers = $user->getRelatedUserList(true);
                            foreach ($allRelatedUsers as $relatedUser) {
                                $relatedUser->setEmailNotVisible();
                                $relatedUser->save();
                            }
                        }
                        break;
                    case 15: // show mail everywhere
                        foreach ($userIdsForAction as $id) {
                            $user = $userService->getUser($id);
                            $user->setEmailVisible();
                            $user->save();
                            $allRelatedUsers = $user->getRelatedUserList(true);
                            foreach ($allRelatedUsers as $relatedUser) {
                                $relatedUser->setEmailVisible();
                                $relatedUser->save();
                            }
                        }
                        break;
                }

                $returnUrl = $this->generateUrl('app_portalsettings_accountindex', [
                    'portalId' => $portal->getId(),
                ]);

                if (0 != $accountIndex->getIndexViewAction()) {
                    $this->addFlash('performedSuccessfully', $returnUrl);

                    return $this->redirectToRoute('app_portalsettings_accountindex', [
                        'portalId' => $portal->getId(),
                    ]);
                }
            }
        }

        return $this->render('portal_settings/account_index.html.twig', [
            'form' => $form,
            'filterForm' => $filterForm,
            'pagination' => $pagination,
            'portalUsersForAccounts' => $portalUsersForAccounts,
            'portal' => $portal,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/accountindex/sendmail/{recipients}/{action}', defaults: ['action' => 'user-account_send_mail'])]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function accountIndexSendMail(
        $recipients,
        $action,
        Request $request,
        LegacyEnvironment $legacyEnvironment,
        UserService $userService,
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        RouterInterface $router,
        ContactFormHelper $contactFormHelper,
        AccountMail $accountMail
    ): Response {
        // @see accountIndexPerformUser for why the check sits here.
        foreach (explode(',', (string) $recipients) as $subjectId) {
            $this->denyAccessUnlessGranted(ItemVoter::EDIT, (int) $subjectId);
        }

        $currentUser = $userService->getCurrentUserItem();

        $recipientArray = [];
        $recipientIds = explode(', ', (string) $recipients);
        foreach ($recipientIds as $recipientId) {
            $user = $userService->getUser($recipientId);
            $recipientArray[] = $user;
        }

        $sendMail = new AccountIndexSendMail();
        $sendMail->setRecipients($recipientArray);

        $chosenAction = $action ?? 'user-account_send_mail';
        $multipleRecipients = count($recipientArray) > 1;
        $body = $accountMail->generateBody($recipientArray[0], $chosenAction, $multipleRecipients);
        $subject = $accountMail->generateSubject($chosenAction);
        $sendMail->setSubject($subject);
        $sendMail->setMessage($body);

        $form = $this->createForm(AccountIndexSendMailType::class, $sendMail);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($form->get('save')->isClicked()) {
                $sendStatus = $contactFormHelper->handleContactFormSending(
                    $sendMail->getSubject(),
                    $sendMail->getMessage(),
                    $portal->getTitle(),
                    $currentUser,
                    [],
                    $sendMail->getRecipients(),
                    '',
                    $sendMail->getCopyToSender()
                );

                $this->addFlash('mailSend', $sendStatus->isSuccess());
                $this->addFlash('recipientCount', $sendStatus->getNumRecipients());
                $this->addFlash('deliveredRecipients', $sendStatus->getDeliveredRecipients());
                $this->addFlash('failedRecipients', $sendStatus->getFailedRecipients());

                $returnUrl = $this->generateUrl('app_portalsettings_accountindex', [
                    'portalId' => $portal->getId(),
                ]);
                $this->addFlash('savingSuccessfull', $returnUrl);
            } elseif ($form->get('cancel')->isClicked()) {
                return $this->redirectToRoute('app_portalsettings_accountindex', [
                    'portalId' => $portal->getId(),
                ]);
            }
        }

        return $this->render('portal_settings/account_index_send_mail.html.twig', [
            'user' => $currentUser,
            'form' => $form,
            'recipients' => $recipientArray,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/accountindex/detail/{userId}')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    #[IsGranted(ItemVoter::EDIT, subject: 'userId')]
    public function accountIndexDetail(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        UserService $userService,
        Security $security,
        AccountManager $accountManager,
        int $userId
    ): Response {
        $userList = $userService->getListUsers($portal->getId());
        $user = $userService->getUser($userId);
        $accountOfUser = $accountManager->getAccount($user, $portal->getId());

        $key = 0;
        foreach ($userList as $index => $userItem) {
            if ($userItem->getItemID() === $user->getItemID()) {
                $key = $index;
                break;
            }
        }

        $hasNext = $key !== sizeof($userList) - 1;
        $hasPrevious = $key !== 0;

        $form = $this->createForm(AccountIndexDetailType::class, $portal, [
            'hasPrevious' => $hasPrevious,
            'hasNext' => $hasNext,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($form->get('next')->isClicked() || $form->get('previous')->isClicked()) {
                if ($form->get('next')->isClicked()) {
                    if ($key + 1 < sizeof($userList)) {
                        $user = $userList[$key + 1];
                    }
                }
                if ($form->get('previous')->isClicked()) {
                    if ($key > 0) {
                        $user = $userList[$key - 1];
                    }
                }

                return $this->redirectToRoute('app_portalsettings_accountindexdetail', [
                    'portalId' => $portal->getId(),
                    'userId' => $user->getItemID(),
                ]);
            }
        }

        // Ask the rule instead of recomputing it. The previous version granted
        // when the deadline had PASSED — the inverse of what SwitchToUserVoter
        // decides — so the menu offered a take-over link that the firewall then
        // refused. SwitchToUserVoter keeps its own root shortcut, so the
        // separate ROLE_ROOT branch is no longer needed either.
        $canImpersonate = $accountOfUser !== null
            && $security->isGranted('CAN_SWITCH_USER', $accountOfUser);

        return $this->render('portal_settings/account_index_detail.html.twig', [
            'accountOfUser' => $accountOfUser,
            'user' => $user,
            'canImpersonate' => $canImpersonate,
            'authSource' => $accountOfUser?->getAuthSource(),
            'form' => $form,
            'portal' => $portal,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/accountindex/detail/{userId}/edit')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    #[IsGranted(ItemVoter::EDIT, subject: 'userId')]
    public function accountIndexDetailEdit(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        UserService $userService,
        AccountManager $accountManager,
        EntityManagerInterface $entityManager,
        int $userId
    ): Response {
        $user = $userService->getUser($userId);

        $userEdit = new PortalUserEdit();
        $userEdit->setFirstName($user->getFirstname());
        $userEdit->setLastName($user->getLastName());
        $userEdit->setAcademicDegree($user->getTitle());

        $userEdit->setBirthday($user->getBirthday());
        $userEdit->setStreet($user->getStreet());
        $userEdit->setZip($user->getZipcode());
        $userEdit->setCity($user->getCity());
        $userEdit->setWorkspace($user->getOffice());
        $userEdit->setTelephone($user->getTelephone());
        $userEdit->setSecondTelephone($user->getCellularphone());
        $userEdit->setEmail($user->getEmail());
        $userEdit->setICQ($user->getIcq());
        $userEdit->setMSN($user->getMsn());
        $userEdit->setSkype($user->getSkype());
        $userEdit->setYahoo($user->getYahoo());
        $userEdit->setHomepage($user->getHomepage());
        $userEdit->setDescription($user->getDescription());
        // anything other than 'standard' or '-1' allows, as a value stored as a bool did
        $mayCreateContext = $user->getIsAllowedToCreateContext();
        $userEdit->setMayCreateContext(in_array($mayCreateContext, ['standard', '-1'], true) ? $mayCreateContext : '1');

        $form = $this->createForm(AccountIndexDetailEditType::class, $userEdit);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var PortalUserEdit $editAccountIndex */
            $editAccountIndex = $form->getData();

            $account = $accountManager->getAccountForUser($user);

            $account->setFirstname($editAccountIndex->getFirstname());
            $account->setLastname($editAccountIndex->getLastname());
            $account->setEmail($editAccountIndex->getEmail());

            $accountManager->propagateAccountDataToProfiles($account);
            $entityManager->persist($account);
            $entityManager->flush();

            // This is important: propagateAccountDataToProfiles will update the portal user, but changes will be
            // overwritten if not also updated here
            $user->setFirstname($editAccountIndex->getFirstname());
            $user->setLastname($editAccountIndex->getLastname());
            $user->setEmail($editAccountIndex->getEmail());

            $user->setTitle($editAccountIndex->getAcademicDegree());
            $user->setBirthday($editAccountIndex->getBirthday());
            $user->setStreet($editAccountIndex->getStreet());
            $user->setZipcode($editAccountIndex->getZip());
            $user->setCity($editAccountIndex->getCity());

            if ($workspace = $editAccountIndex->getWorkspace()) {
                $user->setOffice($workspace);
            }

            $user->setTelephone($editAccountIndex->getTelephone());
            $user->setCellularphone($editAccountIndex->getSecondTelephone());
            $user->setICQ($editAccountIndex->getIcq());
            $user->setMSN($editAccountIndex->getMsn());
            $user->setSkype($editAccountIndex->getSkype());
            $user->setYahoo($editAccountIndex->getYahoo());
            $user->setHomepage($editAccountIndex->getHomepage());
            $user->setDescription($editAccountIndex->getDescription());

            // 'standard' defers to the auth source, '1' allows, '-1' denies
            $mayCreateContext = $editAccountIndex->getMayCreateContext() ?? 'standard';
            $user->setIsAllowedToCreateContext($mayCreateContext);
            if ('standard' !== $mayCreateContext) {
                $user->getRelatedPortalUserItem()->setIsAllowedToCreateContext($mayCreateContext);
            }

            $returnUrl = $this->generateUrl('app_portalsettings_accountindexdetail', [
                'portalId' => $portal->getId(),
                'userId' => $user->getItemID(),
            ]);
            $user->save();
            $this->addFlash('savedSuccess', $returnUrl);
        }

        return $this->render('portal_settings/account_index_detail_edit.html.twig', [
            'user' => $user,
            'form' => $form,
            'portal' => $portal,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/accountIndex/detail/{userId}/changeStatus')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    #[IsGranted(ItemVoter::EDIT, subject: 'userId')]
    public function accountIndexDetailChangeStatus(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        UserService $userService,
        TranslatorInterface $translator,
        AccountManager $accountManager,
        AuditLogger $auditLogger,
        int $userId
    ): Response {
        $user = $userService->getUser($userId);
        $userChangeStatus = new PortalUserChangeStatus();
        $userChangeStatus->setName($user->getFullName());
        $userChangeStatus->setUserID($user->getUserID());
        $userChangeStatus->setLastLogin($user->getLastLogin());

        $userStatus = (int) $user->getStatus();
        $currentStatus = self::auditStatusName($userStatus);

        $userChangeStatus->setCurrentStatus($translator->trans(ucfirst($currentStatus), [], 'portal'));
        // An account in application has no counterpart among the choices, so
        // nothing is preselected and an empty choice leaves the status alone.
        if ('applying' !== $currentStatus) {
            $userChangeStatus->setNewStatus($currentStatus);
        }
        $userChangeStatus->setContact($user->isContact());
        $userChangeStatus->setLoginIsDeactivated(!$user->getCanImpersonateAnotherUser());
        $userChangeStatus->setImpersonateExpiryDate($user->getImpersonateExpiryDate());

        // Kept aside before the form runs: it writes the submitted values onto
        // the same object, so afterwards there is no earlier state left to
        // compare against.
        $takeOverWasAllowed = $user->getCanImpersonateAnotherUser();
        $takeOverExpiredOn = $user->getImpersonateExpiryDate();

        $form = $this->createForm(AccountIndexDetailChangeStatusType::class, $userChangeStatus);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user = $userService->getUser($userId);

            $account = $accountManager->getAccount($user, $portal->getId());

            /** @var PortalUserChangeStatus $data */
            $data = $form->getData();
            $newStatus = $data->getNewStatus() ?? $currentStatus;
            if (0 == strcmp($newStatus, 'user')) {
                $user->makeUser();
                $accountManager->unlock($account);
            } elseif (0 == strcmp($newStatus, 'reading-user')) {
                $user->setStatus(4);
                $accountManager->unlock($account);
            } elseif (0 == strcmp($newStatus, 'moderator')) {
                $user->makeModerator();
                $accountManager->unlock($account);
            } elseif (0 == strcmp($newStatus, 'close')) {
                $user->reject();
                $accountManager->lock($account);
            }

            if ($data->isContact()) {
                $user->makeContactPerson();
            } else {
                $user->makeNoContactPerson();
            }

            $takeOverIsAllowed = $takeOverWasAllowed;
            $takeOverExpiresOn = $takeOverExpiredOn;
            if ($this->isGranted(RootVoter::ROOT)) {
                $takeOverIsAllowed = !$data->getLoginIsDeactivated();
                $takeOverExpiresOn = $data->getImpersonateExpiryDate();

                $user->setCanImpersonateAnotherUser($takeOverIsAllowed);
                $user->setImpersonateExpiryDate($takeOverExpiresOn);
            }

            $user->save();

            // $currentStatus was read before the form ran, so it still holds
            // what the account was.
            $this->recordStatusChange($auditLogger, $portal, $account, $currentStatus, $newStatus);

            // Withdrawing or time-limiting the right to take an account over is
            // itself an act over who may impersonate whom, so it belongs in the
            // same log. Only root can perform it, and the deadline is compared
            // by day because that is the granularity the form offers.
            $expiryChanged = $takeOverExpiredOn?->format('Y-m-d') !== $takeOverExpiresOn?->format('Y-m-d');
            if ($account instanceof Account && ($takeOverIsAllowed !== $takeOverWasAllowed || $expiryChanged)) {
                $details = ['allowed' => $takeOverIsAllowed];
                if ($takeOverIsAllowed && $takeOverExpiresOn instanceof DateTimeImmutable) {
                    $details['until'] = $takeOverExpiresOn->format('Y-m-d');
                }

                $auditLogger->recordAccountEvent(
                    AuditEvent::AccountTakeOverGrantChanged,
                    $portal,
                    $account,
                    $details
                );
            }

            $returnUrl = $this->generateUrl('app_portalsettings_accountindex', [
                'portalId' => $portal->getId(),
            ]);

            $this->addFlash('performedSuccessfully', $returnUrl);

            return $this->redirectToRoute('app_portalsettings_accountindexdetail', [
                'portalId' => $portal->getId(),
                'userId' => $userId,
            ]);
        }

        return $this->render('portal_settings/account_index_detail_change_status.html.twig', [
            'form' => $form,
            'user' => $user,
            'portal' => $portal,
            'portalId' => $portal->getId(),
            'userId' => $user->getItemID(),
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/accountIndex/detail/{userId}/hidemailallwrks')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    #[IsGranted(ItemVoter::EDIT, subject: 'userId')]
    public function accountIndexDetailHideMailAllWrks(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        UserService $userService,
        int $userId
    ): RedirectResponse {
        $user = $userService->getUser($userId);
        $user->setEmailNotVisible();
        $user->save();

        $relatedUsers = $user->getRelatedUserList();
        foreach ($relatedUsers as $relatedUser) {
            $relatedUser->setEmailNotVisible();
            $relatedUser->save();
        }

        $returnUrl = $this->generateUrl('app_portalsettings_accountindex', [
            'portalId' => $portal->getId(),
        ]);

        $this->addFlash('performedSuccessfully', $returnUrl);

        return $this->redirectToRoute('app_portalsettings_accountindexdetail', [
            'portalId' => $portal->getId(),
            'userId' => $userId,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/accountIndex/detail/{userId}/showmailallwroks')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    #[IsGranted(ItemVoter::EDIT, subject: 'userId')]
    public function accountIndexDetailShowMailAllWroks(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        UserService $userService,
        int $userId
    ): RedirectResponse {
        $user = $userService->getUser($userId);
        $user->setEmailVisible();
        $user->save();

        $relatedUsers = $user->getRelatedUserList();
        foreach ($relatedUsers as $relatedUser) {
            $relatedUser->setEmailVisible();
            $relatedUser->save();
        }

        $returnUrl = $this->generateUrl('app_portalsettings_accountindex', [
            'portalId' => $portal->getId(),
        ]);

        $this->addFlash('performedSuccessfully', $returnUrl);

        return $this->redirectToRoute('app_portalsettings_accountindexdetail', [
            'portalId' => $portal->getId(),
            'userId' => $userId,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/accountIndex/detail/{accountId}/takeOver')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function accountIndexDetailTakeOver(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        #[MapEntity(id: 'accountId')]
        Account $account,
        UserService $userService,
        Request $request
    ): RedirectResponse {
        // Two different questions, both needed. First: does the account belong
        // to the portal in the URL? That is a data question, not a permission
        // one — the session below pairs this portal with the account's auth
        // source, and root (who passes any authorization check) would otherwise
        // build a pair UserProvider cannot resolve.
        if ($account->getPortal()?->getId() !== $portal->getId()) {
            throw $this->createNotFoundException(
                sprintf('Account %d is not an account of portal %d', $account->getId(), $portal->getId())
            );
        }

        // Second: may the acting moderator touch this account? An account has
        // no item id, so that goes through its portal-level user item — the
        // same ITEM_EDIT rule as everywhere else here.
        $this->denyAccessUnlessGranted(ItemVoter::EDIT, $userService->getPortalUser($account)->getItemID());

        // Third: is the take-over possible at all? Asking the same rule the
        // menu asks keeps the route from offering a way the firewall refuses
        // two redirects later.
        $this->denyAccessUnlessGranted('CAN_SWITCH_USER', $account);

        // UserProvider resolves the impersonated account by (username, portal,
        // auth source), so both parts must come from the same account.
        $authSource = $account->getAuthSource();
        if (!$authSource instanceof AuthSource) {
            throw $this->createNotFoundException(sprintf('Account %d has no auth source', $account->getId()));
        }

        $session = $request->getSession();
        $session->set('takeover_context', $portal->getId());
        $session->set('takeover_authSourceId', $authSource->getId());

        return $this->redirectToRoute('app_helper_portalenter', [
            'context' => $portal->getId(),
            '_switch_user' => $account->getUsername(),
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/accountIndex/detail/{userId}/assignWorkspace')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    #[IsGranted(ItemVoter::EDIT, subject: 'userId')]
    public function accountIndexDetailAssignWorkspace(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        Request $request,
        UserService $userService,
        LegacyEnvironment $legacyEnvironment,
        AccountManager $accountManager,
        RoomRepository $roomRepository,
        int $userId
    ): Response {
        $user = $userService->getUser($userId);
        $userAssignWorkspace = new PortalUserAssignWorkspace();
        $userAssignWorkspace->setUserID($user->getUserID());
        $userAssignWorkspace->setName($user->getFullName());
        $userAssignWorkspace->setWorkspaceSelection('0');
        $form = $this->createForm(AccountIndexDetailAssignWorkspaceType::class, $userAssignWorkspace);

        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $choiceWorkspaceId = $form->get('workspaceSelection')->getViewData();
            $chosenRoom = is_string($choiceWorkspaceId) && ctype_digit($choiceWorkspaceId)
                ? $roomRepository->findLiveProjectRoomOfPortal($portal->getId(), (int) $choiceWorkspaceId)
                : null;
            if ($form->get('save')->isClicked() && null !== $chosenRoom) {
                $assignFlag = true;
                $choiceWorkspaceId = $chosenRoom->getItemId();
                $user = $userService->getUser($userId);
                $relatedUsers = $user->getRelatedUserList();
                foreach ($relatedUsers as $relatedUser) {
                    if ($relatedUser->getContextID() == $choiceWorkspaceId) {
                        $assignFlag = false;
                        break;
                    }
                }

                if ($assignFlag) {
                    $formData = $form->getData();
                    $newUser = $user->cloneData();
                    $projectRoomManager = $legacyEnvironment->getEnvironment()->getProjectManager();
                    $newAssignedRoom = $projectRoomManager->getItem($choiceWorkspaceId);
                    $newUser->setContextID($newAssignedRoom->getItemID());
                    $newUser->setUserComment($formData->getDescriptionOfParticipation());
                    $newUser->save();

                    $newUser->makeUser();
                    $newUser->save();

                    $account = $accountManager->getAccount($newUser, $portal->getId());
                    $accountManager->unlock($account);

                    $returnUrl = $this->generateUrl('app_portalsettings_accountindex', [
                        'portalId' => $portal->getId(),
                    ]);

                    $this->addFlash('performedSuccessfully', $returnUrl);

                    return $this->redirectToRoute('app_portalsettings_accountindexdetail', [
                        'portalId' => $portal->getId(),
                        'userId' => $userId,
                    ]);
                }

                $this->addFlash('unsuccessful', 'Already assigned');
            } elseif ($form->get('search')->isClicked()) {
                $user = $userService->getUser($userId);
                $userAssignWorkspace = new PortalUserAssignWorkspace();
                $userAssignWorkspace->setUserID($user->getUserID());
                $userAssignWorkspace->setName($user->getFullName());
                $userAssignWorkspace->setWorkspaceSelection('0');

                $formData = $form->getData();

                $form = $this->createForm(AccountIndexDetailAssignWorkspaceType::class, $userAssignWorkspace);

                $projectRooms = $roomRepository->findLiveProjectRoomsOfPortalMatching(
                    $portal->getId(),
                    (string) $formData->getSearchForWorkspace(),
                    20,
                );

                $choiceArray = [];

                foreach ($projectRooms as $currentRoom) {
                    $choiceArray[$currentRoom->getTitle()] = $currentRoom->getItemID();
                }

                $formOptions = [
                    'label' => 'Select workspace',
                    'expanded' => false,
                    'placeholder' => false,
                    'choices' => $choiceArray,
                    'translation_domain' => 'portal',
                    'required' => false,
                ];

                $form->add('workspaceSelection', ChoiceType::class, $formOptions);

                return $this->render('portal_settings/account_index_detail_assign_workspace.html.twig', [
                    'portal' => $portal,
                    'form' => $form,
                    'user' => $user,
                ]);
            }
        }

        return $this->render('portal_settings/account_index_detail_assign_workspace.html.twig', [
            'portal' => $portal,
            'form' => $form,
            'user' => $user,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/accountIndex/detail/{accountId}/changePassword')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function accountIndexDetailChangePassword(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
        #[MapEntity(id: 'accountId')]
        Account $account,
        Request $request,
        UserService $userService,
        UserPasswordHasherInterface $passwordHasher,
        ManagerRegistry $managerRegistry,
        AuditLogger $auditLogger
    ): Response {
        $portalUser = $userService->getPortalUser($account);

        // @see accountIndexDetailTakeOver — scoped via the portal user item.
        $this->denyAccessUnlessGranted(ItemVoter::EDIT, $portalUser->getItemID());

        $formData = [
            'userName' => $account->getFirstname() . ' ' . $account->getLastname(),
            'userId' => $account->getUsername(),
            'password' => '',
        ];
        $form = $this->createForm(AccountIndexDetailChangePasswordType::class, $formData);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            $account->setPassword($passwordHasher->hashPassword($account, $data['password']));

            $em = $managerRegistry->getManager();
            $em->persist($account);
            $em->flush();

            // The password itself is never part of the record — that someone
            // else set it is the fact worth keeping.
            $auditLogger->recordAccountEvent(AuditEvent::AccountPasswordReset, $portal, $account);
        }

        return $this->render('portal_settings/account_index_detail_change_password.html.twig', [
            'form' => $form,
            'portalUser' => $portalUser,
            'portal' => $portal,
        ]);
    }

    #[Route(path: '/portal/{portalId}/settings/translations')]
    #[IsGranted('PORTAL_MODERATOR', subject: 'portal')]
    public function translations(
        #[MapEntity(id: 'portalId')]
        Portal $portal,
    ): Response {
        return $this->render('portal_settings/translations.html.twig', [
            'portal' => $portal,
        ]);
    }

    private function generateRedirectForAuthType(string $type, Portal $portal)
    {
        switch ($type) {
            case 'ldap':
                return $this->redirectToRoute('app_portalsettings_authldap', [
                    'portalId' => $portal->getId(),
                ]);
            case 'shib':
                return $this->redirectToRoute('app_portalsettings_authshibboleth', [
                    'portalId' => $portal->getId(),
                ]);
            case 'oidc':
                return $this->redirectToRoute('app_portalsettings_authoidc', [
                    'portalId' => $portal->getId(),
                ]);
            case 'guest':
                return $this->redirectToRoute('app_portalsettings_authguest', [
                    'portalId' => $portal->getId(),
                ]);
            default:
            case 'commsy':
                return $this->redirectToRoute('app_portalsettings_authlocal', [
                    'portalId' => $portal->getId(),
                ]);
        }
    }

    /**
     * Records a change of an account's status, whichever form performed it.
     *
     * Only a real change is worth recording: the forms are also submitted to
     * set the contact flag alone, or for accounts that already have the status.
     */
    private function recordStatusChange(
        AuditLogger $auditLogger,
        Portal $portal,
        ?Account $account,
        string $previousStatus,
        string $newStatus
    ): void {
        if ($account instanceof Account && $newStatus !== $previousStatus) {
            $auditLogger->recordAccountEvent(
                AuditEvent::AccountStatusChanged,
                $portal,
                $account,
                ['from' => $previousStatus, 'to' => $newStatus]
            );
        }
    }

    /**
     * Name of a portal user status as the audit log stores it. The detail form
     * offers the same words for the statuses it can set, and their capitalised
     * form is the translation key.
     */
    private static function auditStatusName(int $status): string
    {
        return match ($status) {
            0 => 'close',
            1 => 'applying',
            3 => 'moderator',
            4 => 'reading-user',
            default => 'user',
        };
    }
}
