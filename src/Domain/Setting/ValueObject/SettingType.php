<?php

declare(strict_types = 1);

namespace App\Domain\Setting\ValueObject;

/**
 * O formato do valor de uma configuração — o painel escolhe o campo de
 * edição por ele, e o SettingDefinition confere o valor com ele.
 *
 * - text: qualquer texto de uma linha;
 * - boolean: true/false (1/0, on/off e yes/no também valem e viram true/false);
 * - choice: um dos valores de SettingDefinition::$choices;
 * - url: http(s)://host[:porta][/caminho]; `{hostname}` vale no lugar do host;
 * - regex: um padrão do PCRE sem delimitadores (como o NelmioCorsBundle usa),
 *   ou `*` para qualquer um;
 * - host_list: hosts separados por vírgula (`.exemplo.com` vale para os
 *   subdomínios, como no Vite), ou `*` para qualquer um;
 * - origin_list: origens (https://host[:porta]) separadas por vírgula;
 * - dsn: esquema://..., como o DSN do mailer ou do Sentry da API;
 * - sentry_dsn: o de um projeto do Sentry para o navegador,
 *   https://chave@host/número. Sem senha: a configuração é pública, e o DSN
 *   do email colado ali por engano chegaria a quem abre o site.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
enum SettingType: string
{
    case Text = 'text';
    case Boolean = 'boolean';
    case Choice = 'choice';
    case Url = 'url';
    case Regex = 'regex';
    case HostList = 'host_list';
    case OriginList = 'origin_list';
    case Dsn = 'dsn';
    case SentryDsn = 'sentry_dsn';
}
