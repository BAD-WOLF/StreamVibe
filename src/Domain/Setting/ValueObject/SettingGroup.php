<?php

declare(strict_types = 1);

namespace App\Domain\Setting\ValueObject;

/**
 * Os grupos em que o painel de configurações mostra as variáveis, na ordem
 * do painel. Other: as variáveis que os arquivos .env e o cofre definem e o
 * catálogo não conhece (SettingCatalog::unknown()).
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
enum SettingGroup: string
{
    case Application = 'application';
    case Security = 'security';
    case Email = 'email';
    case Integrations = 'integrations';
    case Logging = 'logging';
    case Front = 'front';
    case Other = 'other';
}
