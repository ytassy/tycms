# Calendriers iCal et automatisation

L'action `ical::listEvents` lit un flux iCal public et retourne ses événements
dans une fenêtre. Elle complète les actions `google_calendar::*` : celles-ci
passent par l'API Google et le compte de service, alors qu'un flux iCal se lit
avec une simple URL, sans authentification. Google Agenda, Outlook, Nextcloud
ou un agenda associatif exposent souvent une telle adresse.

## Obtenir l'URL du flux

- **Google Agenda** : paramètres de l'agenda → **Adresse publique au format
  iCal**. L'agenda doit être public, ou l'URL secrète de l'agenda doit être
  utilisée.
- **Outlook / Microsoft 365** : partage de l'agenda → **Publier un calendrier**
  → lien ICS.
- **Autres** : l'URL se termine généralement par `.ics`.

`webcal://` est accepté comme alias de `https://`. Les adresses `http://` et
`https://` sont autorisées, mais la destination doit être **publique**.

Une URL secrète d'agenda privé est un secret : elle est enregistrée dans la
source du scénario et dans les arguments du journal d'exécution. Elle est donc
visible par les comptes qui peuvent modifier le scénario ou consulter ses runs.
Pour un agenda privé, préférer un calendrier dédié publié, ou vérifier qui a
accès à l'automatisation du Space.

## Action

| Action | Rôle |
| --- | --- |
| `ical::listEvents` | Lister les événements d'un flux iCal sur une période. |

### Paramètres

| Paramètre | Type | Défaut | Rôle |
| --- | --- | --- | --- |
| `url` | chaîne | obligatoire | Adresse du flux iCal public. |
| `days_max` | entier | `30` | Jours parcourus après maintenant, sans borne haute. |
| `days_min` | entier | `0` | Jours parcourus avant maintenant, sans borne haute. |
| `filter_keyword` | chaîne | vide | Ne garde que les titres contenant ce texte. |
| `filter_keyword_no` | chaîne | vide | Exclut les titres contenant ce texte. |
| `time_zone` | chaîne | fuseau du Space | Fuseau IANA d'affichage, par exemple `Europe/Paris`. |
| `max_results` | entier | `100` | Nombre maximal d'événements, de 1 à 500. |

La fenêtre va de `maintenant - days_min` à `maintenant + days_max`. `days_min`
vaut `0` par défaut : la fenêtre commence à l'instant présent, comme l'ancien
formulaire. `days_min: 7` ajoute les événements des sept derniers jours, y
compris ceux qui ont commencé avant et qui sont encore en cours.

Les filtres portent sur le titre (`SUMMARY`) et ignorent la casse. Un filtre
vide ne filtre rien. Un événement en cours au début de la fenêtre est inclus ;
un événement terminé ne l'est pas.

### Résultat

Chaque événement est une map :

| Champ | Type | Rôle |
| --- | --- | --- |
| `uid` | chaîne | Identifiant iCal de l'événement. |
| `summary` | chaîne | Titre. |
| `description` | chaîne | Description, sans les échappements iCal. |
| `location` | chaîne | Lieu. |
| `start` | date | Début, dans le fuseau d'affichage. |
| `end` | date | Fin, dans le fuseau d'affichage. |
| `all_day` | booléen | Journée entière. |
| `recurring` | booléen | Événement produit par une récurrence. |

Les événements sont triés par début ; `max_results` garde les premiers de la
fenêtre. Les événements annulés (`STATUS:CANCELLED`) sont ignorés. Pour une journée entière, `start` est le minuit local du jour et
`end` est **exclusif** : un événement du 20 novembre se termine le 21 novembre.

Les dates sont des valeurs date du langage. Utiliser `date::format` pour un
libellé, `date::toIso` pour obtenir une chaîne ISO 8601, ou directement
`date::isSameDay`, `date::addDays`, etc.

### Exemple

```php
$evenements = ical::listEvents(
    "https://calendar.google.com/calendar/ical/exemple/public/basic.ics",
    days_max: 60,
    days_min: 7,
    filter_keyword: "atelier",
    filter_keyword_no: "annulé",
    time_zone: "Europe/Paris",
    max_results: 50
);

foreach ($evenements as $evenement) {
    $libelle = date::format($evenement->start, "l d F à H:i")
        . " — " . $evenement->summary;

    util::log($libelle);
}
```

Pour créer ensuite un événement Google à partir d'une entrée iCal :

```php
$debut = date::toIso($evenement->start);
$fin = date::toIso($evenement->end);

google_calendar::createEvent(
    "primary",
    $evenement->summary,
    $debut,
    $fin,
    description: $evenement->description,
    location: $evenement->location
);
```

## Récurrences et fuseaux

Le moteur suit les règles iCalendar : `RRULE`, `EXDATE`, `RDATE`,
`RECURRENCE-ID`, `DURATION`, journées entières et `VTIMEZONE`. Les occurrences
sont calculées dans le fuseau de l'événement, puis ramenées dans le fuseau
d'affichage. Une réunion hebdomadaire à 10 h reste donc à 10 h locales après un
changement d'heure.

Une occurrence déplacée par `RECURRENCE-ID` remplace l'occurrence d'origine,
même si elle sort de la fenêtre ou y entre. Une occurrence annulée par un
`RECURRENCE-ID` portant `STATUS:CANCELLED` est retirée.

Le fuseau d'un événement vient de son `TZID`. Les identifiants IANA
(`Europe/Paris`) et les noms Windows courants (`Romance Standard Time`) sont
reconnus. Un `VTIMEZONE` personnalisé est accepté s'il porte un
`X-LIC-LOCATION` avec un nom IANA. Un `TZID` que le moteur ne sait pas résoudre
rend le flux illisible plutôt que de produire une heure silencieusement fausse.
Les heures flottantes, sans `TZID` ni `Z`, sont interprétées dans le fuseau
d'affichage.

## Sécurité et limites

- Seules les adresses **publiques** sont acceptées. Une IP privée, réservée ou
  de bouclage, les métadonnées cloud et le réseau interne sont refusés avant
  toute connexion. Le nom d'hôte est résolu une fois et l'adresse est épinglée
  pour la requête.
- Aucune redirection n'est suivie, les identifiants dans l'URL sont refusés,
  les délais sont courts et la réponse est bornée à 5 Mo.
- L'URL et le contenu du flux ne sont jamais écrits dans les journaux
  applicatifs. Un échec produit un code stable (`ICAL_ADDRESS_REFUSED`,
  `ICAL_DNS_FAILED`, `ICAL_FETCH_ERROR`, `ICAL_RESPONSE_TOO_LARGE`,
  `ICAL_PARSE_ERROR`, `ICAL_EXPANSION_LIMIT`, `ICAL_URL_REFUSED`).
- `days_min` et `days_max` sont des entiers positifs sans borne haute. Une
  période très large peut parcourir beaucoup d'occurrences anciennes : le flux
  est alors refusé avec `ICAL_EXPANSION_LIMIT` au-delà de 500 000 occurrences
  parcourues. Réduire la période ou utiliser un flux plus ciblé.
- Le résultat est limité à 500 événements par le moteur de scénarios, qui borne
  aussi les tableaux à 500 éléments. `max_results` reste donc entre 1 et 500.
- Quand un événement porte à la fois `RDATE` et `RRULE`, le moteur développe
  `RDATE` et ignore `RRULE`. Cette combinaison est rare ; un flux Google
  utilise `RRULE` avec `EXDATE`.
- L'action est en lecture (`READ`) et exige `plg_automation__PUBLISH` à la
  publication du scénario.
