<?php

namespace YTassy\Tycms\Session;

use YTassy\Tycms\BaseApplicationItem;

/** Vérification du compte et révocation de ses sessions. */
class SessionManager extends BaseApplicationItem
{
    public function isUserActive(int $userId): bool
    {
        return $this->db->selectOneOrNull(
            'SELECT id FROM users WHERE id = % AND blocked = 0 LIMIT 1',
            [$userId],
        ) !== null;
    }

    public function deleteUserSessions(int $userId): bool
    {
        // Les sessions PHP n'offrent pas d'index partagé par utilisateur.
        $supported = $this->app->getConf()->session_handler === 'database';
        if ($supported) {
            $this->db->execute('DELETE FROM sessions WHERE user_id = %', [$userId]);
        }

        // Effacer aussi la session courante en mémoire pour éviter de la réutiliser.
        if ($this->session->getUserId() === $userId) {
            $this->session->destroy();
        }

        return $supported;
    }
}
