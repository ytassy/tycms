<?php

require_once __DIR__ . '/configuration.base.php';

class Configuration extends ConfigurationBase
{
    public int $configVersion = 1;

    // Réglages propres au site de développement.
    public $debug = true;
    public $RESET_DATABASE = 0; // RESET DATA BASE AT EACH REQUEST
    public $site_name = 'Mon site';
    public $mailonline = true;

    // Limites MFA de développement : mêmes valeurs que les défauts.
    // Le défaut de production reste défini dans configuration.base.php.
    public int $mfa_send_window_seconds = 900; // fenêtre des plafonds SMS/e-mail
    public int $mfa_sms_send_window_max = 5; // SMS maximum sur la fenêtre
    public int $mfa_email_send_window_max = 20; // e-mails maximum sur la fenêtre
    public int $mfa_daily_send_max = 50; // SMS + e-mail sur 24 h
    public int $mfa_send_cooldown_seconds = 20; // délai entre deux envois du même challenge
    public int $mfa_challenge_max_attempts = 20; // tentatives par challenge
    public int $mfa_account_max_failures = 30; // échecs par compte sur la fenêtre
    public int $mfa_failure_window_seconds = 900; // fenêtre des échecs
    public int $mfa_reauth_ttl_seconds = 600; // validité de la réauthentification
    public int $mfa_enrollment_ttl_seconds = 600; // validité d'un challenge d'enrôlement

    // Journal des e-mails : activé par défaut, rétention de 90 jours.
    // public bool $mail_log_enabled = true;
    // public int $mail_log_retention_days = 90;

    // Plafond de destinataires d'un événement notifiable ; la valeur héritée
    // de ConfigurationBase vaut 2000. Toute valeur inférieure à 1 vaut 1.
    // public int $notification_max_recipients = 2000;

    // Afficher toutes les erreurs PHP en développement ; la production garde display_errors à false.
    public bool $display_errors = true;
    public int $error_reporting_level = E_ALL;

    // Désactiver uniquement ces deux extensions facultatives pour ce site.
    public array $core_extensions_enabled = [
        'plg_tools' => true,
        'plg_matrix' => true,
        'plg_automation' => true
    ];


    // Le développement utilise aussi HTTP ; la base conserve cookie_secure pour la production.
    public $session_php_start_options = [
        'cookie_httponly' => true,
        'cookie_secure' => false,
        'use_strict_mode' => true,
    ];

    // Déclaration locale requise par la bascule de maintenance de l’updater.
    public $offline = false;

    // Jeton de la route CRON globale, appelée chaque minute par la crontab.
    // Laisser vide pour désactiver la route /cron.
    public string $cron_token = 'dev';

    public string $job_worker_token = "dev";

    // Jeton DEV de l’éditeur SQL Dataviz. Ne pas réutiliser en production.
    public string $dataviz_sql_token = 'dataviz-dev-sql-token-2f8c1a7e4b9d6c3f5a0e8b1d4c7a9e2f';

    // Limites spécifiques à cet environnement ; les autres options sont héritées.
    public int $page_max_size = 2_000_000;
    public int $page_diagram_max_size = 500_000;

    // Budgets MCP de développement : valeurs hautes pour tester l'édition de pages.
    public int $mcp_max_source_bytes = 262_144;
    public int $mcp_max_run_seconds = 45;
    public int $mcp_max_loop_iterations_per_loop = 50_000;
    public int $mcp_max_loop_iterations = 200_000;
    public int $mcp_max_call_depth = 64;
    public int $mcp_max_action_calls = 1_000;
    public int $mcp_max_output_bytes = 8_388_608;

    // Adapter les paramètres fournis par Docker.
    public function __construct()
    {
        // Le mode dev utilise le serveur Vite démarré par start.sh sur :3000.
        $this->dev = filter_var(getenv('APP_DEV') ?: 'true', FILTER_VALIDATE_BOOLEAN);
        $this->db_host = getenv('DB_HOST') ?: 'mariadb';
        $this->db_dbname = getenv('DB_NAME');
        $this->db_user = getenv('DB_USER');
        $this->db_password = getenv('DB_PASSWORD');
        $this->secret = getenv('APP_SECRET');

        // Normaliser après les valeurs propres à cet environnement.
        parent::__construct();
    }
}
