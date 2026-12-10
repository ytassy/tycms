<?php

declare(strict_types=1);

namespace YTassy\Tycms\CoreExts\Form\Question\Native;

/**
 * Catalogue serveur des codes pays ISO 3166-1 alpha-2.
 *
 * La liste est figée dans le code pour que la validation ne dépende ni d'une
 * extension PHP facultative ni d'un appel réseau. Un code inconnu est refusé
 * plutôt que stocké puis interprété plus tard.
 */
final class CountryCodeCatalog
{
    /**
     * Codes officiels, séparés par des espaces pour rester compacts.
     *
     * L'ordre suit les continents ; il n'a aucune incidence sur la validation.
     */
    private const CODES = <<<'CODES'
AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ
BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ
CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ
DE DJ DK DM DO DZ
EC EE EG EH ER ES ET
FI FJ FK FM FO FR
GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY
HK HM HN HR HT HU
ID IE IL IM IN IO IQ IR IS IT
JE JM JO JP
KE KG KH KI KM KN KP KR KW KY KZ
LA LB LC LI LK LR LS LT LU LV LY
MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ
NA NC NE NF NG NI NL NO NP NR NU NZ
OM
PA PE PF PG PH PK PL PM PN PR PS PT PW PY
QA
RE RO RS RU RW
SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ
TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ
UA UG UM US UY UZ
VA VC VE VG VI VN VU
WF WS
YE YT
ZA ZM ZW
CODES;

    /** @var array<string, true>|null */
    private static ?array $index = null;

    /** Le code est-il un code pays officiel ? */
    public static function contains(string $code): bool
    {
        return isset(self::index()[$code]);
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::index());
    }

    /** @return array<string, true> */
    private static function index(): array
    {
        if (self::$index === null) {
            $codes = preg_split('/\s+/', trim(self::CODES)) ?: [];
            self::$index = array_fill_keys($codes, true);
        }

        return self::$index;
    }
}
