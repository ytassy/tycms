<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Core\WF;

use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\UserGroups;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Acl\Permissions;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventActorType;
use YTassy\Tycms\CoreExts\Core\ExtensionApi\V1\Event\EventAudience;
use YTassy\Tycms\CoreExts\Core\Helper\ServiceAccountTokenHelper;
use YTassy\Tycms\CoreExts\Core\Helper\TraitAllHelpers;
use YTassy\Tycms\Response\ExceptionResponse;
use YTassy\Tycms\WF\BaseWF;

/**
 * Workflow métier des comptes de service et de leurs jetons d'API.
 *
 * Un compte de service est une ligne `users` de type `service`, sans mot de
 * passe, porteuse de groupes/rôles/permissions comme un compte ordinaire.
 */
final class WFServiceAccount extends BaseWF
{
    use TraitAllHelpers;

    /** @return list<array{id:int, spaceId:int, name:string, lastName:string, email:string, type:string, tokensCount:int}> */
    public function list(): array
    {
        $this->assertRoot();

        $rows = $this->db->select(
            'SELECT u.id, u.space_id, u.first_name, u.last_name, u.email, '
            . '(SELECT COUNT(*) FROM api_tokens t WHERE t.user_id = u.id) AS token_count '
            . 'FROM users u WHERE u.type = % ORDER BY u.id',
            ['service'],
        );

        return array_map(static fn (object $row): array => [
            'id' => (int) $row->id,
            'spaceId' => (int) $row->space_id,
            'name' => (string) $row->first_name,
            'lastName' => (string) $row->last_name,
            'email' => (string) $row->email,
            'type' => 'service',
            'tokensCount' => (int) $row->token_count,
        ], $rows);
    }

    /** @return array<string, mixed> */
    public function create(string $name, string $email, int $spaceId): array
    {
        $this->assertRoot();

        $space = $this->coreSpaceHelper->getAllSpacesByIds()[$spaceId] ?? null;

        if ($space === null) {
            ExceptionResponse::throwWarning('Espace invalide.');
        }

        $name = trim($name);
        $email = trim($email);

        if ($name === '' || $email === '') {
            ExceptionResponse::throwWarning('Le nom et l’adresse e-mail du compte sont requis.');
        }

        if ($this->coreUserAdminHelper->emailExists($email)) {
            ExceptionResponse::throwWarning('Cette adresse e-mail est déjà utilisée.');
        }

        // Un compte de service n'a pas de mot de passe : la colonne reste vide,
        // ce qui empêche toute connexion interactive par identifiant.
        //
        // Volontairement, cet INSERT n'utilise pas UserRegistrationHelper : il
        // n'émet donc pas `core.user.created`. Un compte de service ne doit ni
        // déclencher les scénarios de bienvenue, ni passer par le parcours de
        // rattachement d'un compte utilisateur.
        $this->db->execute(
            'INSERT INTO users (space_id, type, first_name, last_name, email, password, params, register_date) '
            . "VALUES (%, 'service', %, '', %, '', '{}', current_timestamp())",
            [$spaceId, $name, $email],
        );
        $userId = (int) $this->db->getLastInsertId();

        // Le groupe personnel porte les rôles du compte, comme pour un compte
        // ordinaire ; son nom le distingue des groupes « user-{id} ».
        $this->db->execute(
            'INSERT INTO user_groups (space_id, parent_id, `type`, `name`) VALUES (%, %, 1, %)',
            [$spaceId, UserGroups::GROUP_USERS, 'service-' . $userId],
        );
        $groupId = (int) $this->db->getLastInsertId();

        $this->db->execute('INSERT INTO user_groups_map (user_id, group_id) VALUES (%, %)', [$userId, $groupId]);

        $this->emitServiceEvent(
            type: 'core.service_account.created',
            spaceId: $spaceId,
            userId: $userId,
            userName: $name,
            audience: EventAudience::globalPermission(Permissions::ROOT, 1),
        );

        return [
            'id' => $userId,
            'spaceId' => $spaceId,
            'name' => $name,
            'email' => $email,
            'type' => 'service',
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function tokens(int $userId): array
    {
        $this->assertRoot();
        $this->assertServiceAccount($userId);

        // Le secret n'est jamais relu : seule sa trace est listée ici.
        $rows = $this->db->select(
            'SELECT id, name, space_id, expires_at, last_used_at, revoked_at, created '
            . 'FROM api_tokens WHERE user_id = % ORDER BY id DESC',
            [$userId],
        );

        return array_map(static fn (object $row): array => [
            'id' => (int) $row->id,
            'name' => (string) $row->name,
            'spaceId' => $row->space_id === null ? null : (int) $row->space_id,
            'expiresAt' => $row->expires_at === null ? null : (string) $row->expires_at,
            'lastUsedAt' => $row->last_used_at === null ? null : (string) $row->last_used_at,
            'revoked' => $row->revoked_at !== null,
            'created' => (string) $row->created,
        ], $rows);
    }

    /** @return array{id: int, token: string} */
    public function createToken(int $userId, string $name, ?int $spaceId, ?string $expiresAt): array
    {
        $this->assertRoot();
        $this->assertServiceAccount($userId);

        $name = trim($name);

        if ($name === '') {
            ExceptionResponse::throwWarning('Le nom du jeton est requis.');
        }

        $expires = ($expiresAt !== null && $expiresAt !== '') ? new \DateTimeImmutable($expiresAt) : null;

        $token = $this->tokenHelper()->createToken($userId, $name, $spaceId, $expires);
        $account = $this->serviceAccountIdentity($userId);

        $this->emitServiceEvent(
            type: 'core.api_token.created',
            spaceId: (int) $account->space_id,
            userId: $userId,
            userName: $this->displayName($account),
            data: ['name' => mb_substr($name, 0, 100)],
            subjectType: 'api_token',
            subjectId: (int) $token['id'],
            audience: EventAudience::globalPermission(Permissions::ROOT, 1),
        );

        return $token;
    }

    public function revokeToken(int $tokenId): bool
    {
        $this->assertRoot();

        $token = $this->db->selectOneOrNull(
            'SELECT id, user_id, name FROM api_tokens WHERE id = % LIMIT 1',
            [$tokenId],
        );

        if ($token === null || !$this->tokenHelper()->revoke($tokenId)) {
            return false;
        }

        $account = $this->serviceAccountIdentity((int) $token->user_id);

        $this->emitServiceEvent(
            type: 'core.api_token.revoked',
            spaceId: (int) $account->space_id,
            userId: (int) $token->user_id,
            userName: $this->displayName($account),
            data: ['name' => mb_substr((string) $token->name, 0, 100)],
            subjectType: 'api_token',
            subjectId: $tokenId,
            audience: EventAudience::globalPermission(Permissions::ROOT, 1),
        );

        return true;
    }

    /**
     * Supprime un compte de service et son groupe personnel.
     *
     * Les jetons d'API suivent la cascade de la clé étrangère. Aucun autre
     * compte ne peut être supprimé par ce parcours.
     */
    public function delete(int $userId): bool
    {
        $this->assertRoot();
        $this->assertServiceAccount($userId, true);

        // La plage d'identifiants réservée porte les comptes système, dont
        // celui de la file. Aucune suppression n'est permise, même à ROOT ;
        // leurs droits et leurs jetons restent modifiables séparément.
        if ($this->coreUserAdminHelper->isReservedId($userId)) {
            ExceptionResponse::throwWarning('Les comptes d’identifiant réservé ne peuvent pas être supprimés.');
        }

        // Le groupe personnel porte les rôles du compte : le supprimer avec lui.
        $account = $this->serviceAccountIdentity($userId);

        $this->emitServiceEvent(
            type: 'core.service_account.deleted',
            spaceId: (int) $account->space_id,
            userId: $userId,
            userName: $this->displayName($account),
            audience: EventAudience::globalPermission(Permissions::ROOT, 1),
        );

        $groupId = $this->coreUserAdminHelper->getPersonalGroupId($userId, true);
        $this->coreUserAdminHelper->deleteUser($userId, $groupId);

        return true;
    }

    private function serviceAccountIdentity(int $userId): object
    {
        $account = $this->db->selectOneOrNull(
            'SELECT id, space_id, type, first_name, last_name FROM users WHERE id = % LIMIT 1',
            [$userId],
        );

        if ($account === null || $account->type !== 'service') {
            ExceptionResponse::throwWarning('Compte de service introuvable.');
        }

        return $account;
    }

    private function displayName(object $account): string
    {
        $name = trim(((string) ($account->first_name ?? '')) . ' ' . ((string) ($account->last_name ?? '')));

        return $name !== '' ? $name : sprintf('Compte %d', (int) $account->id);
    }

    /**
     * Émet un événement de compte de service ou de jeton d'API.
     *
     * @param array<string, mixed> $data
     */
    private function emitServiceEvent(
        string $type,
        int $spaceId,
        int $userId,
        string $userName,
        array $data = [],
        ?string $subjectType = 'user',
        ?int $subjectId = null,
        ?EventAudience $audience = null,
    ): void {
        $actorId = $this->session->getUserId();
        $userName = mb_substr($userName, 0, 100);

        $this->coreEventEmitter->emit(
            type: $type,
            spaceId: $spaceId,
            data: [
                'user' => ['id' => $userId, 'name' => $userName],
                ...$data,
            ],
            audience: $audience,
            actorId: $actorId,
            actorType: $actorId === null ? EventActorType::SYSTEM : EventActorType::USER,
            subjectType: $subjectType,
            subjectId: $subjectId ?? $userId,
        );
    }

    private function assertRoot(): void
    {
        if (!$this->coreAclHelper->isRoot()) {
            ExceptionResponse::throwDanger('Action réservée au super administrateur.');
        }
    }

    private function assertServiceAccount(int $userId, bool $lock = false): void
    {
        $user = $this->db->selectOneOrNull(
            'SELECT id, type FROM users WHERE id = %' . ($lock ? ' FOR UPDATE' : '') . ' LIMIT 1',
            [$userId],
        );

        if ($user === null || $user->type !== 'service') {
            ExceptionResponse::throwWarning('Compte de service introuvable.');
        }
    }

    private function tokenHelper(): ServiceAccountTokenHelper
    {
        /** @var ServiceAccountTokenHelper $helper */
        $helper = $this->getSharedExtensionsClass(ServiceAccountTokenHelper::class);

        return $helper;
    }
}
