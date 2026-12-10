<?php

namespace YTassy\Tycms\CoreExts\Core\ExtensionApi\Traits;

use YTassy\Tycms\TraitFrameworkSharedExtensions;
use YTassy\Tycms\CoreExts\Core\Helper\Frontend\CustomScriptsHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Frontend\FrontendAssets;
use YTassy\Tycms\CoreExts\Core\JobQueue\JobQueue;
use YTassy\Tycms\CoreExts\Core\JobQueue\JobTrafficTrigger;
use YTassy\Tycms\CoreExts\Core\Helper\Video\SecureVideoHelper;
use YTassy\Tycms\CoreExts\Core\Helper\ShortCode\ShortCodeHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Fonts\FontHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Acl\AclUserResolver;
use YTassy\Tycms\CoreExts\Core\Helper\Event\EventLogHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Ai\AiGatewayHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Ai\AiProviderHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Crypt\CryptHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Mail\MailHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Mail\EmailTemplateRegistry;
use YTassy\Tycms\CoreExts\Core\Helper\Mail\EmailTemplateHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationChannelAccessHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationConnectionHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationDeliveryHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationDeliverySender;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationPreferenceHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationRateLimitHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Notification\NotificationSiteSettingsHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Language\LanguageCatalogRegistry;
use YTassy\Tycms\CoreExts\Core\Helper\Language\LanguageTranslator;
use YTassy\Tycms\CoreExts\Core\Helper\Language\LanguageProjectionHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Language\PublicLocaleHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Menu\MenuHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Redirect\RedirectHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageFileList;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageHistoryHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Page\PageComponentRegistry;
use YTassy\Tycms\CoreExts\Core\Helper\Session\BrowserSessionPropertyHelper;
use YTassy\Tycms\CoreExts\Core\Helper\SsoProviderHelper;
use YTassy\Tycms\CoreExts\Core\Helper\OAuthGrantHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Space\SpaceLanguageHelper;
use YTassy\Tycms\CoreExts\Core\Helper\Template\TemplateHelper;
use YTassy\Tycms\CoreExts\Core\Helper\UserHelper;
use YTassy\Tycms\CoreExts\Core\Helper\UserRegistrationHelper;
use YTassy\Tycms\CoreExts\Core\Event\EventEmitter;
use YTassy\Tycms\CoreExts\Core\Event\EventDefinitionRegistry;
use YTassy\Tycms\CoreExts\Core\Notification\NotificationChannelRegistry;

trait TraitCoreSharedHelpers
{
    use TraitFrameworkSharedExtensions;
    use TraitCoreLang;

    protected FrontendAssets $coreFrontendAssets {
        get { return $this->getSharedExtensionsClass(FrontendAssets::class); }
    }

    /** Scripts publics personnalisés déclarés dans la configuration du plugin Core. */
    protected CustomScriptsHelper $coreCustomScriptsHelper {
        get { return $this->getSharedExtensionsClass(CustomScriptsHelper::class); }
    }

    protected JobTrafficTrigger $coreJobTrafficTrigger {
        get { return $this->getSharedExtensionsClass(JobTrafficTrigger::class); }
    }

    protected JobQueue $coreJobQueue {
        get { return $this->getSharedExtensionsClass(JobQueue::class); }
    }

    protected SecureVideoHelper $coreSecureVideoHelper {
        get { return $this->getSharedExtensionsClass(SecureVideoHelper::class); }
    }

    protected ShortCodeHelper $coreShortCodeHelper {
        get { return $this->getSharedExtensionsClass(ShortCodeHelper::class); }
    }

    protected FontHelper $coreFontHelper {
        get { return $this->getSharedExtensionsClass(FontHelper::class); }
    }

    protected LanguageCatalogRegistry $coreLanguageCatalogRegistry {
        get { return $this->getSharedExtensionsClass(LanguageCatalogRegistry::class); }
    }

    protected LanguageTranslator $coreLanguageTranslator {
        get { return $this->getSharedExtensionsClass(LanguageTranslator::class); }
    }

    protected LanguageProjectionHelper $coreLanguageProjectionHelper {
        get { return $this->getSharedExtensionsClass(LanguageProjectionHelper::class); }
    }

    protected PublicLocaleHelper $corePublicLocaleHelper {
        get { return $this->getSharedExtensionsClass(PublicLocaleHelper::class); }
    }

    protected AiProviderHelper $coreAiProviderHelper {
        get { return $this->getSharedExtensionsClass(AiProviderHelper::class); }
    }

    protected AiGatewayHelper $coreAiGatewayHelper {
        get { return $this->getSharedExtensionsClass(AiGatewayHelper::class); }
    }

    protected SpaceHelper $coreSpaceHelper {
        get { return $this->getSharedExtensionsClass(SpaceHelper::class); } 
    }

    protected SpaceLanguageHelper $coreSpaceLanguageHelper {
        get { return $this->getSharedExtensionsClass(SpaceLanguageHelper::class); }
    }

    protected MailHelper $coreMailHelper {
        get { return $this->getSharedExtensionsClass(MailHelper::class); }
    }

    protected EmailTemplateRegistry $coreEmailTemplateRegistry {
        get { return $this->getSharedExtensionsClass(EmailTemplateRegistry::class); }
    }

    protected EmailTemplateHelper $coreEmailTemplateHelper {
        get { return $this->getSharedExtensionsClass(EmailTemplateHelper::class); }
    }

    protected CryptHelper $coreCryptHelper {
        get { return $this->getSharedExtensionsClass(CryptHelper::class); }
    }

    protected AclHelper $coreAclHelper {
        get { return $this->getSharedExtensionsClass(AclHelper::class); } 
    }

    /** Résolution inverse d’audience, bornée par un `limit` obligatoire. */
    protected AclUserResolver $coreAclUserResolver {
        get { return $this->getSharedExtensionsClass(AclUserResolver::class); }
    }

    /** Écriture et purge du journal métier des événements. */
    protected EventLogHelper $coreEventLogHelper {
        get { return $this->getSharedExtensionsClass(EventLogHelper::class); }
    }

    /** Point d’émission des événements métier. */
    protected EventEmitter $coreEventEmitter {
        get { return $this->getSharedExtensionsClass(EventEmitter::class); }
    }

    /** Boîte de réception des notifications. */
    protected NotificationHelper $coreNotificationHelper {
        get { return $this->getSharedExtensionsClass(NotificationHelper::class); }
    }

    protected UserHelper $coreUserHelper {
        get { return $this->getSharedExtensionsClass(UserHelper::class); } 
    }

    protected NotificationChannelAccessHelper $coreNotificationChannelAccessHelper {
        get { return $this->getSharedExtensionsClass(NotificationChannelAccessHelper::class); }
    }

    /** Connexions personnelles Telegram, Slack et Discord. */
    protected NotificationConnectionHelper $coreNotificationConnectionHelper {
        get { return $this->getSharedExtensionsClass(NotificationConnectionHelper::class); }
    }

    /** Lecture d'administration et purge de l'historique des livraisons. */
    protected NotificationDeliveryHelper $coreNotificationDeliveryHelper {
        get { return $this->getSharedExtensionsClass(NotificationDeliveryHelper::class); }
    }

    /** Envoi d'une notification par un canal, partagé par le job et le test. */
    protected NotificationDeliverySender $coreNotificationDeliverySender {
        get { return $this->getSharedExtensionsClass(NotificationDeliverySender::class); }
    }

    /** Préférences par événement et par connexion. */
    protected NotificationPreferenceHelper $coreNotificationPreferenceHelper {
        get { return $this->getSharedExtensionsClass(NotificationPreferenceHelper::class); }
    }

    /** Limitation de débit des écritures personnelles de notification. */
    protected NotificationRateLimitHelper $coreNotificationRateLimitHelper {
        get { return $this->getSharedExtensionsClass(NotificationRateLimitHelper::class); }
    }

    /** Réglages d'installation des notifications, dont le bot Telegram de site. */
    protected NotificationSiteSettingsHelper $coreNotificationSiteSettingsHelper {
        get { return $this->getSharedExtensionsClass(NotificationSiteSettingsHelper::class); }
    }

    /** Catalogue des types de canaux de notification. */
    protected NotificationChannelRegistry $coreNotificationChannelRegistry {
        get { return $this->getSharedExtensionsClass(NotificationChannelRegistry::class); }
    }

    /** Catalogue des types d’événements métier. */
    protected EventDefinitionRegistry $coreEventDefinitionRegistry {
        get { return $this->getSharedExtensionsClass(EventDefinitionRegistry::class); }
    }

    protected UserRegistrationHelper $coreUserRegistrationHelper {
        get { return $this->getSharedExtensionsClass(UserRegistrationHelper::class); }
    }

    protected MenuHelper $coreMenuHelper {
        get { return $this->getSharedExtensionsClass(MenuHelper::class); } 
    }

    protected PageFileList $corePageFileList {
        get { return $this->getSharedExtensionsClass(PageFileList::class); }
    }

    protected PageHelper $corePageHelper {
        get { return $this->getSharedExtensionsClass(PageHelper::class); } 
    }

    protected PageHistoryHelper $corePageHistoryHelper {
        get { return $this->getSharedExtensionsClass(PageHistoryHelper::class); }
    }

    protected PageComponentRegistry $corePageComponentRegistry {
        get { return $this->getSharedExtensionsClass(PageComponentRegistry::class); }
    }

    protected TemplateHelper $coreTemplateHelper {
        get { return $this->getSharedExtensionsClass(TemplateHelper::class); } 
    }

    /** Résolution et persistance des redirections d'URL internes. */
    protected RedirectHelper $coreRedirectHelper {
        get { return $this->getSharedExtensionsClass(RedirectHelper::class); }
    }



    protected SsoProviderHelper $coreSsoProviderHelper {
        get { return $this->getSharedExtensionsClass(SsoProviderHelper::class); }
    }

    protected OAuthGrantHelper $coreOAuthGrantHelper {
        get { return $this->getSharedExtensionsClass(OAuthGrantHelper::class); }
    }

    protected BrowserSessionPropertyHelper $coreBrowserSessionPropertyHelper {
        get { return $this->getSharedExtensionsClass(BrowserSessionPropertyHelper::class); }
    }

    
}
