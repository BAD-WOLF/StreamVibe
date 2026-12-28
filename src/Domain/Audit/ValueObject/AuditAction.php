<?php

declare(strict_types = 1);

namespace App\Domain\Audit\ValueObject;

/**
 * O que uma entrada do log de auditoria registra: as ações de quem
 * administra as contas (e, pelo console, quem tem acesso ao servidor).
 *
 * O valor é o que vai para o banco e para a API (`action`); nunca mude o
 * valor de um caso que já existe, ou as entradas antigas deixam de ser
 * lidas.
 *
 * NOTA (nov/2026): criado com a administração de contas.
 *
 * NOTA (dez/2026): SettingChanged e SettingReset — o owner grava ou remove
 * o override de uma configuração. Sem conta afetada (target null); a
 * configuração vai em details.setting.
 *
 * JwtKeysGenerated e JwtKeysUploaded — o owner troca o par de chaves do JWT;
 * details leva o ambiente e as impressões digitais (nunca as chaves).
 *
 * CharactersUploaded e CharactersCleared — o owner envia um zip de
 * personagens ou apaga todas; details leva as contagens.
 */
enum AuditAction: string
{
    case UserVerified = 'user_verified';
    case VerificationResent = 'verification_resent';
    case UserBlocked = 'user_blocked';
    case UserUnblocked = 'user_unblocked';
    case RoleChanged = 'role_changed';
    case SessionsRevoked = 'sessions_revoked';
    case UserDeleted = 'user_deleted';
    case SettingChanged = 'setting_changed';
    case SettingReset = 'setting_reset';
    case JwtKeysGenerated = 'jwt_keys_generated';
    case JwtKeysUploaded = 'jwt_keys_uploaded';
    case VaultKeysGenerated = 'vault_keys_generated';
    case VaultKeysUploaded = 'vault_keys_uploaded';
    case CharactersUploaded = 'characters_uploaded';
    case CharactersCleared = 'characters_cleared';

    /**
     * Os valores (para o Choice dos Request DTOs).
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn(self $action): string => $action->value, self::cases());
    }
}
