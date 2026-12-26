<?php

declare(strict_types = 1);

namespace App\Application\Setting\DTO\Shared\Response\Model;

use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Uma configuração no painel do owner (GET /owner/settings e a resposta de
 * gravar ou remover um override):
 *
 *     {"name": "LOG_LEVEL", "group": "logging", "type": "choice",
 *      "secret": false, "overridable": true, "allows_empty": false,
 *      "choices": ["debug", "info", ...],
 *      "override": {"value": "debug", "readable": true, ...},
 *      "sources": [{"origin": "default", "value": "info", "active": true, ...}]}
 *
 * - group / type: um dos valores de SettingGroup / SettingType;
 * - secret: o valor nunca sai da API (SettingSource);
 * - overridable: o owner pode gravar um valor no banco
 *   (POST /owner/settings/{name}); false = só no servidor;
 * - allows_empty: "" é um valor válido;
 * - choices: os valores aceitos (type "choice"); vazia nos outros tipos;
 * - override: o valor gravado no banco, ou null. Quando existe e abre
 *   (readable), é o que vale;
 * - sources: as fontes do ambiente, da que vale mais para a que vale menos,
 *   com `active` na que o ambiente usa — a que volta a valer quando o
 *   override sai.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class SettingSummary {
    /**
     * @param string                                                                         $name
     * @param string                                                                         $group
     * @param string                                                                         $type
     * @param bool                                                                           $secret
     * @param bool                                                                           $overridable
     * @param bool                                                                           $allowsEmpty
     * @param list<string>                                                                   $choices
     * @param \App\Application\Setting\DTO\Shared\Response\Model\SettingOverrideSummary|null $override
     * @param list<\App\Application\Setting\DTO\Shared\Response\Model\SettingSource>         $sources
     */
    public function __construct(
        public private(set) string $name {
            /**
             * @return string
             */ get => $this->name;
        },
        public private(set) string $group {
            /**
             * @return string
             */ get => $this->group;
        },
        public private(set) string $type {
            /**
             * @return string
             */ get => $this->type;
        },
        public private(set) bool $secret {
            /**
             * @return bool
             */ get => $this->secret;
        },
        public private(set) bool $overridable {
            /**
             * @return bool
             */ get => $this->overridable;
        },
        #[SerializedName('allows_empty')]
        public private(set) bool $allowsEmpty {
            /**
             * @return bool
             */ get => $this->allowsEmpty;
        },
        public private(set) array $choices {
            /**
             * @return list<string>
             */ get => $this->choices;
        },
        public private(set) ?SettingOverrideSummary $override {
            /**
             * @return \App\Application\Setting\DTO\Shared\Response\Model\SettingOverrideSummary|null
             */ get => $this->override;
        },
        public private(set) array $sources {
            /**
             * @return list<\App\Application\Setting\DTO\Shared\Response\Model\SettingSource>
             */ get => $this->sources;
        },
    ) {
    }
}
