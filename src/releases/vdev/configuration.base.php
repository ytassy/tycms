<?php

class ConfigurationBase
{
    /** Version du contrat attendu ; indépendante de la version du logiciel. */
    public const CURRENT_CONFIG_VERSION = 1;

    // Valeurs livrées historiquement ou montrées dans le fichier d'exemple.
    private const DEFAULT_FIRST_ADMIN_EMAIL = 'admin@admin15531.org';
    private const EXAMPLE_FIRST_ADMIN_EMAIL = 'admin@example.com';
    private const DEFAULT_FIRST_ADMIN_PASSWORD = 'admin';
    private const EXAMPLE_FIRST_ADMIN_PASSWORD = 'REMPLACER_PAR_UN_MOT_DE_PASSE_LONG_ET_UNIQUE';
    private const DEFAULT_SECRET = 'xxxxxxxxxxxx';
    private const EXAMPLE_SECRET = 'REMPLACER_PAR_UN_SECRET_LONG_ET_ALEATOIRE';

    /** Version de la configuration locale ; garder 1 comme défaut pour les anciens fichiers. */
    public int $configVersion = 1;

    private const OPTIONAL_CORE_EXTENSIONS = [
        'plg_tools' => true,
        'plg_matrix' => true,
        'plg_automation' => true,
        'plg_form' => true,
        'plg_tracking' => true,
        'plg_dataviz' => true,
    ];

    /** @var array<string, bool> Tools, Matrix, Automation, Form, Tracking et Dataviz sont chargés par défaut ; TyCatalog omis suit le mode DEV. */
    public array $core_extensions_enabled = self::OPTIONAL_CORE_EXTENSIONS;

	public $debug = false;
	public $dev = false;
	public $RESET_DATABASE = false; // RESET DATA BASE AT EACH REQUEST

	/** Afficher les erreurs PHP dans la réponse HTTP ; garder false en production. */
	public bool $display_errors = false;

	/** Niveau error_reporting appliqué au bootstrap ; la production ignore seulement les dépréciations. */
	public int $error_reporting_level = E_ALL & ~E_DEPRECATED;

	/** Écrire les erreurs PHP dans le journal du serveur ; garder true quand display_errors est false. */
	public bool $log_errors = true;


	// php | database : seule la base permet de révoquer toutes les sessions d'un compte
	// après une réinitialisation de mot de passe ; avec PHP, les autres sessions restent actives.
	public $session_handler = 'database';
	public $session_lifetime = 3600; // secondes

	/** Délai minimal entre deux demandes de récupération du même compte, en secondes. */
	public int $password_reset_request_delay = 60;
	/** Durée de validité d'un lien de récupération, en secondes (30 minutes). */
	public int $password_reset_token_lifetime = 1800;
	public $session_php_start_options = [
		'cookie_httponly' => true,
		'cookie_secure'   => true,
		'use_strict_mode' => true,
	];

    public $offline = false;
	public $offline_message = '
		<div style="font-size: 300%; margin-bottom:30px"><i class="fa-solid fa-screwdriver-wrench"></i></div>
		<div style="font-size: 130%;">Ce site est en maintenance. <br />Merci de revenir ultérieurement.</div>
	';
    // Clé de chiffrement des secrets : format libre, valeur longue et aléatoire recommandée.
    // Conserver exactement la même valeur entre les déploiements.
    public $secret = self::DEFAULT_SECRET;

    // Jeton de la route CRON globale, appelée chaque minute par la crontab.
    // Laisser vide pour désactiver la route /cron.
    public string $cron_token = '';

    // Jeton du worker de la file de jobs, appelé par un second CRON.
    // Distinct de cron_token : chaque route a son secret et sa rotation.
    // Laisser vide pour désactiver la route /queue-worker.
    public string $job_worker_token = '';

    // Jeton de sécurité qui autorise la création de datasets SQL libres dans Dataviz.
    // Laisser vide pour désactiver l'éditeur SQL, même pour ROOT. Ce secret
    // n'est jamais stocké en base ni renvoyé au navigateur.
    public string $dataviz_sql_token = '';

    // Déclenchement du worker par le trafic : une page publique porte un appel
    // asynchrone quand des jobs sont dus. Mettre false pour s'en remettre au
    // seul CRON de la file.
    public bool $job_traffic_trigger = true;

    // Serveurs de distribution HTTPS, consultés dans cet ordre en cas de panne.
    // Le client arrête la vérification sur signature invalide ou paquet altéré.
    public array $update_servers = [
        'https://update.tycms.fr/index.php'
    ];

    /** @var array<string, string> Clés publiques Ed25519 reconnues, en base64. */
    public array $update_trusted_public_keys = [
        'release-1' => 'eoUy4eKEJ0H2I5t1XRMCnBYYDnH/m5pbqFievQZyxnk=',
    ];

    // Canal de diffusion accepté : « prod » (défaut) ou « beta ».
    // « beta » fait aussi proposer les versions de bêta, à réserver aux installations d'essai.
    public string $update_channel = 'prod';

	public $site_name = 'Tycms';

	public $first_admin_email = self::DEFAULT_FIRST_ADMIN_EMAIL;
	public $first_admin_password = self::DEFAULT_FIRST_ADMIN_PASSWORD;
	
	public $db_type = 'mysqli';
	public $db_host = '127.0.0.1';
	public $db_user = 'xxxxxxxxxx';
	public $db_password = 'xxxxxxxxxxx';
	public $db_dbname = 'xxxxxxxxxxxx';
	//public $db_prefix = 'app_';
	public $db_encryption = 0;
	public $db_ssl_verifyservercert = false;
	public $db_ssl_key = '';
	public $db_ssl_cert = '';
	public $db_ssl_ca = '';
	public $db_ssl_cipher = '';

	public $mailonline = false;

	/** Journaliser les e-mails sortants dans la table `mail_logs`. */
	public bool $mail_log_enabled = true;

	/** Durée de conservation du journal des e-mails, en jours (1 à 3650). */
	public int $mail_log_retention_days = 90;

	/**
	 * Plafond global de destinataires d’un événement notifiable.
	 *
	 * Une audience qui le dépasse n’est jamais tronquée : elle est journalisée
	 * et aucune notification n’est créée. Toute valeur inférieure à 1 est
	 * ramenée à 1 à la lecture.
	 */
	public int $notification_max_recipients = 2000;

	/**
	 * Limites MFA par compte.
	 *
	 * Les envois SMS, e-mail et Telegram ont chacun leur plafond sur la même fenêtre
	 * `mfa_send_window_seconds` ; `mfa_daily_send_max` plafonne tous les canaux
	 * sur 24 heures. `mfa_send_cooldown_seconds` sépare deux envois d'un même
	 * challenge. Les autres valeurs règlent les tentatives, le blocage et les
	 * fenêtres de réauthentification/enrôlement.
	 */
	/** Fenêtre glissante, en secondes, des deux plafonds d’envoi ci-dessous. */
	public int $mfa_send_window_seconds = 900;
	/** Nombre maximal d’envois SMS par compte sur cette fenêtre. */
	public int $mfa_sms_send_window_max = 5;
	/** Nombre maximal d’envois e-mail par compte sur cette fenêtre. */
	public int $mfa_email_send_window_max = 20;
	/** Nombre maximal de demandes Telegram par compte sur cette fenêtre. */
	public int $mfa_telegram_send_window_max = 5;
	/** Nombre maximal d’envois SMS, e-mail et Telegram confondus par compte sur 24 heures. */
	public int $mfa_daily_send_max = 50;
	/** Délai minimal, en secondes, entre deux envois du même challenge. */
	public int $mfa_send_cooldown_seconds = 20;
	/** Nombre de tentatives de code autorisées dans un challenge avant fermeture. */
	public int $mfa_challenge_max_attempts = 20;
	/** Nombre d’échecs MFA autorisés par compte sur la fenêtre d’échec. */
	public int $mfa_account_max_failures = 30;
	/** Fenêtre glissante, en secondes, qui compte les échecs et déclenche le blocage. */
	public int $mfa_failure_window_seconds = 900;
	/** Durée de validité, en secondes, de la fenêtre de réauthentification. */
	public int $mfa_reauth_ttl_seconds = 600;
	/** Durée de validité, en secondes, d’un challenge d’enrôlement. */
	public int $mfa_enrollment_ttl_seconds = 600;

	/** Chemin disque des médias ; garder le défaut public pour servir les URL /medias/. */
	public string $medias_root = APP_ROOT . '/public/medias';

	/** Bibliothèque partagée ; à exposer sous /assets/fonts/ si déplacée. */
	public string $fonts_root = APP_ROOT . '/public/assets/fonts';

	/** Racine privée des paquets TyCatalog ; hors de la racine HTTP publique. */
	public string $ty_catalog_storage_root = APP_ROOT . '/var/ty_catalog';

	/** Poids maximal du JSON d'une page, en octets ; plafond absolu de 5 000 000. */
	public int $page_max_size = 1_000_000;

	/** Poids maximal d'un SVG de page, données de réédition comprises, en octets. */
	public int $page_diagram_max_size = 250_000;

	/** Taille maximale d'un média téléversé, en octets. */
	public int $media_max_upload_size = 25 * 1024 * 1024;

	/** Taille maximale d'une source Markdown, en octets. */
	public int $markdown_max_input_bytes = 2_000_000;

	/** Pourcentage de la limite Markdown à partir duquel l'éditeur avertit. */
	public int $markdown_warn_at_percent = 80;

	/** Taille maximale de la source d'un programme exécuté par le serveur MCP, en octets. */
	public int $mcp_max_source_bytes = 131_072;

	/** Durée maximale d'un run MCP, en secondes. */
	public int $mcp_max_run_seconds = 45;

	/** Itérations maximales par boucle dans un programme MCP. */
	public int $mcp_max_loop_iterations_per_loop = 50_000;

	/** Itérations maximales cumulées dans un programme MCP. */
	public int $mcp_max_loop_iterations = 200_000;

	/** Profondeur maximale des appels de fonction dans un programme MCP. */
	public int $mcp_max_call_depth = 64;

	/** Nombre maximal d'appels d'action par run MCP. */
	public int $mcp_max_action_calls = 1_000;

	/** Taille maximale de la sortie de main() d'un run MCP, en octets. */
	public int $mcp_max_output_bytes = 4_194_304;

	/** @var list<string> Extensions de médias acceptées, sans le point initial. */
	public array $media_allowed_extensions = [
		'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg',
		'pdf', 'txt', 'scss', 'js', 'csv', 'json',
		'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
		'mp3', 'wav', 'ogg', 'm4a', 'aac', 'mp4', 'webm',
		'zip', 'm3u8', 'ts', 'key', 'keyinfo', 'crypt'
	];

	/**
	 * Extensions autorisées aux seuls comptes ROOT.
	 *
	 * Ces formats sont interprétés après coup et pourraient donc changer le
	 * comportement du site : un SCSS importé puis compilé par une template ou un
	 * outil de build, un JS chargé par un outil. Les laisser téléverser ou
	 * renommer à un porteur de `MEDIA_CRUD` donnerait un moyen d'exécution
	 * différée, sans passer par l'ACL de code.
	 *
	 * Cette liste doit être incluse dans `media_allowed_extensions` ; une
	 * extension qui n'y figure pas est refusée à tous, ROOT compris.
	 *
	 * @var list<string>
	 */
	public array $media_root_only_extensions = [
		'scss', 'js',
	];
	
	public string $log_path = APP_ROOT . '/logs';

    /** Quotas indépendants : fichiers actifs et archives compris, en octets. */
    public array $log_levels = [
        'INFO' => ['retention_days' => 90, 'max_bytes' => 50_000_000],
        'WARNING' => ['retention_days' => 90, 'max_bytes' => 50_000_000],
        'ERROR' => ['retention_days' => 90, 'max_bytes' => 50_000_000],
    ];
    public int $log_max_file_bytes = 10_000_000;
	public string $tmp_path = APP_ROOT . '/tmp';

    public function __construct()
    {
        // Les constructeurs locaux appellent le parent après leurs propres affectations.
        $this->normalize();
    }

    /** Refuser un secret partagé avant d'ouvrir une installation de production. */
    public function assertInstallationSecret(): void
    {
        if ($this->dev === true) {
            return;
        }

        if (!is_string($this->secret)
            || trim($this->secret) === ''
            || in_array(trim($this->secret), [self::DEFAULT_SECRET, self::EXAMPLE_SECRET], true)) {
            throw new \YTassy\Tycms\Logging\LogEventException(
                'INSTALL_SECRET_REQUIRED',
                'Renseignez un secret long et aléatoire propre à cette installation dans configuration.php.',
                'application',
                level: 'ERROR',
            );
        }
    }

    /** À appeler avant de créer le premier compte privilégié ou le schéma initial. */
    public function assertFirstAdministratorSettings(): void
    {
        // Les fixtures et outils de développement conservent leurs valeurs locales.
        if ($this->dev === true) {
            return;
        }

        $email = $this->first_admin_email;
        $password = $this->first_admin_password;

        if (!is_string($email)
            || strlen($email) > 100
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || in_array(strtolower($email), [self::DEFAULT_FIRST_ADMIN_EMAIL, self::EXAMPLE_FIRST_ADMIN_EMAIL], true)
            || !is_string($password)
            || strlen($password) < 12
            || strlen($password) > 72
            || str_contains($password, "\0")
            || trim($password) === ''
            || in_array(trim($password), [self::DEFAULT_FIRST_ADMIN_PASSWORD, self::EXAMPLE_FIRST_ADMIN_PASSWORD], true)) {
            throw new \YTassy\Tycms\Logging\LogEventException(
                'INSTALL_ADMIN_SETTINGS_REQUIRED',
                'Renseignez une adresse valide et un mot de passe de 12 à 72 octets propres au premier administrateur.',
                'application',
                level: 'ERROR',
            );
        }
    }

    /** Adapter le contrat en mémoire, sans réécrire la configuration ni ses secrets. */
    public function normalize(): void
    {
        // Refuser un contrat inconnu plutôt que d'interpréter des options incompatibles.
        if ($this->configVersion < 1 || $this->configVersion > self::CURRENT_CONFIG_VERSION) {
            throw new UnexpectedValueException('Version de configuration non prise en charge.');
        }

        // Valider les seuls interrupteurs autorisés sans assouplir les extensions indispensables.
        // TyCatalog reste hors du const car son activation par défaut dépend du mode DEV.
        foreach ($this->core_extensions_enabled as $identifier => $enabled) {
            if ((!array_key_exists($identifier, self::OPTIONAL_CORE_EXTENSIONS)
                    && $identifier !== 'plg_ty_catalog')
                || !is_bool($enabled)) {
                throw new UnexpectedValueException(
                    'core_extensions_enabled accepte seulement plg_tools, plg_matrix, plg_automation, plg_form, plg_tracking, plg_dataviz et plg_ty_catalog avec des booléens.'
                );
            }
        }

        // Tools, Matrix, Automation, Form, Tracking et Dataviz restent actives
        // par défaut ; TyCatalog omis suit dev.
        $this->core_extensions_enabled += self::OPTIONAL_CORE_EXTENSIONS;

        // Ajouter ici les conversions successives lors d'une évolution du contrat.
        // Les nouvelles options simples sont déjà fournies par les propriétés héritées.
        $this->configVersion = self::CURRENT_CONFIG_VERSION;
    }

    /**
     * Appliquer les réglages PHP d'erreurs, appelés une fois par le bootstrap web.
     *
     * Garder ce traitement hors du constructeur : les tests et les outils CLI
     * construisent aussi une configuration et ne doivent pas modifier
     * l'environnement PHP de leur processus.
     */
    public function applyPhpErrorSettings(): void
    {
        // Ne pas interrompre le site si l'hébergement interdit ini_set() ;
        // le php.ini du serveur reste alors la seule autorité.
        if (function_exists('ini_set')) {
            // Masquer les erreurs dans la réponse évite d'exposer chemins et détails internes.
            ini_set('display_errors', $this->display_errors ? '1' : '0');

            // Conserver une trace serveur : sans elle, une erreur masquée devient invisible.
            ini_set('log_errors', $this->log_errors ? '1' : '0');
        }

        // Le niveau ne couvre que les erreurs non interceptées par l'application.
        if (function_exists('error_reporting')) {
            error_reporting($this->error_reporting_level);
        }
    }
}
