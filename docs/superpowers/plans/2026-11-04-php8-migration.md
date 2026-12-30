# Migrazione del kernel a PHP 8 — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** il kernel eZ Publish legacy di Opencontent (branch `php8`) gira senza errori fatali né deprecazioni del kernel su PHP 8.3, e resta compatibile con PHP 7.4.

**Architecture:** si parte dal nostro fork (`master` = `2020.1000.16`), si fa il merge di Netgen `ibexa-support`, si prendono con cherry-pick i fix recenti di Mugo, poi si correggono a mano i punti residui. Ogni correzione deve funzionare uguale su 7.4 e 8.3. La verifica avviene con il lint 7.4/8.3, con PHPStan in CI e con un avvio reale del CMS su PHP 8.3 (`php8-testenv/`).

**Tech Stack:** PHP 7.4 / 8.3, eZ Publish legacy, zetacomponents, PostgreSQL 10, Docker (`webdevops/php-nginx:8.3-alpine`), PHPStan 2.x, PHPCompatibility `dev-develop`.

**Spec:** analisi della scelta della base: [Base kernel per PHP 8](https://claude.ai/artifact/7cmgiu2j6UoLcWqQprsXWw). Questo piano registra anche il lavoro già fatto e le decisioni aperte.

## Global Constraints

- PHP supportato dal kernel: `^7.4 || ^8.1` (`composer.json`). Obiettivo di esercizio: 8.2 o 8.3.
- Nessuna sintassi esclusiva di PHP 8: niente tipi `mixed`, union type, `match`, nullsafe, argomenti con nome, promozione nel costruttore.
- Return type delle interfacce interne: si usa `#[\ReturnTypeWillChange]` sulla riga sopra il metodo, mai un tipo dichiarato.
- Firme con un parametro opzionale prima di uno obbligatorio: si toglie il default (PHP lo ignorava già). Mai aggiungere default alle firme: romperebbe le estensioni che ridefiniscono il metodo.
- Le nostre patch restano: eZURLAliasML (limite di profondità, niente reparenting inutile), formato del log con IP e identificatore, conversione eZTimestamp disattivata, `EZINI_*` in `ezini.php`, `composer.json` con nome `ezsystems/ezpublish-legacy` e `opencontent/ezjscore`.
- Nessuna funzionalità nuova che non serva a PHP 8: le funzionalità di Mugo e Netgen entrano solo con una decisione esplicita (vedi Decisioni aperte).
- Ogni file PHP toccato passa `php -l` con 7.4 e con 8.3.
- Messaggi di commit in inglese. Quando li scrive un agente finiscono con `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. **Cache DFS dopo una cancellazione o uno spostamento:** dopo `delete()`, `fileMove()` o `move()` di un file in cluster, la lettura successiva di `metaData` deve ricaricare i metadati dal DB, non restituire `null` per sempre (Task 1).
2. **CLI con debug attivo:** uno script in `bin/php/` con `--debug` su PHP 8.3 non deve emettere deprecazioni per `fputs(null)` quando il report di debug è vuoto (Task 1).
3. **Template con `{for}` compilati:** con `TemplateCompile=enabled` i template compilati non devono contenere `${...}` (Task 1).
4. **Sessioni su DB:** con `Handler=ezpSessionHandlerDB` login e logout devono funzionare su 8.3. La correzione c'è (`31b11a6cd1`), ma il test d'uso va fatto (Task 3).
5. **Output HTML con apici singoli:** da PHP 8.1 `htmlspecialchars` converte anche `'`. Con D1 = comportamento 7.4 il kernel passa `ENT_COMPAT | ENT_HTML401` ovunque, anche nel codice generato per i template compilati (Task 4). Restano da controllare le estensioni non incluse nel kernel.

---

## Fatto

| Data | Cosa | Commit |
| --- | --- | --- |
| 2026-12-30 | Task 4 (D1 = comportamento 7.4): flag `ENT_COMPAT \| ENT_HTML401` espliciti nelle 42 chiamate segnalate da PHPCompatibility, nel codice che `\|wash` genera per i template compilati e nelle funzioni di `simpletags`. Nell'ambiente di prova un titolo con `l'acqua "pura"` esce come su 7.4 (`l'acqua &quot;pura&quot;`) | `1ce4a11881`, `b6174274e5` |
| 2026-12-29 | Task 3: test d'uso su PHP 8.3 (login e logout, 18 nodi di 17 classi, modifica e pubblicazione di una notizia con testo ricco, ricerca, API, cron, sessioni su DB). Corretti due errori del kernel: sessioni su DB che non partivano mai (`read()` restituiva `false`, rotto anche su 7.4; il login andava in ricorsione infinita) e `eZContentClass::dataMap()` | `cdac240b57`, `a64e2c44fd` |
| 2026-12-29 | Task 2: workflow `php-compat` (lint con PHP 7.4 e 8.3 su tutti i file PHP fuori dai test; PHPStan livello 0 con regole PHP 8.2 e baseline di 233 errori) | `576637965a` |
| 2026-11-12 | Task 1: deprecazioni a runtime del kernel. `${uniqid}` nel `{for}`, metadati DFS ricaricati dopo `delete`/`move` (bug anche su 7.4), `fputs(null)` in `ezscript`, `href` null in `eZURI::transformURI()`, `#[\AllowDynamicProperties]` su `eZPersistentObject` (50 classi del kernel con 146 campi non dichiarati, più le estensioni) e campi dichiarati in `eZSiteData`. Nell'ambiente di prova: 0 deprecazioni del kernel | `cc8111fc39`, `fe8906f175`, `5b93eaf7ba` |
| 2026-11-04 | Messaggi dei nostri commit riscritti in inglese (albero identico) e push di `php8` su GitHub | — |
| 2026-11-04 | Deprecazioni di firme e return type (27 return type con `#[\ReturnTypeWillChange]`, 15 firme), `count(false)` in ezoe | `1557b602fe` |
| 2026-11-04 | Quattro errori fatali di PHP 8: `session_module_name('user')`, `implode` invertito in OAuth, `crypt()` senza salt in LDAP, precedenza `.`/`-` nell'export | `31b11a6cd1` |
| 2026-11-04 | Sintassi `$str{$i}` nel datatype ISBN e in WebDAV | `14d59ebdd6` |
| 2026-11-04 | Revert di 4 cherry-pick fuori scopo: 2 README di Mugo, migrazione `data_text` solo MySQL 8, permesso obbligatorio su `ezjscnode` | `82192d94f2`, `9f79b581f7`, `daf598e801`, `f6349d0e6e` |
| 2026-11-04 | 32 cherry-pick puliti da Mugo (2023–2026): fix PHP 8.2/8.3, SameSite, deprecazioni in `ezdebug`, ecc. Elenco con `git log --grep 'cherry picked from' master..php8` | `5a29b7d2e6` … `5c5306bb5d` |
| 2026-11-04 | Merge di `netgen/ezpublish-legacy@ibexa-support` con 7 conflitti risolti tenendo le nostre patch | `f319c251e8` |
| 2026-11-04 | Avvio reale del CMS su PHP 8.3 con il kernel `php8`: home, backend, login e `openapi.json` rispondono 200, nessun errore fatale | — |
| 2026-11-03 | Scelta della base: Netgen e cherry-pick di Mugo, con analisi pubblicata | — |

Stato misurato dopo `1557b602fe` (analisi statica di `kernel/` e `lib/` con PHP 8.2):

| Controllo | `master` | `php8` |
| --- | --- | --- |
| File con errore fatale di sintassi | 4 | 0 |
| Errori PHPCompatibility | 25 | 5 (falsi positivi verificati) |
| Return type / firme deprecate | 62 | 0 |
| Proprietà dinamiche segnalate da PHPStan | 1.291 | 58 (quasi tutte nelle classi REST che estendono zetacomponents, da verificare a runtime) |

---

## Task 1: Deprecazioni a runtime nel kernel

Le ha trovate l'avvio reale (`var/log/deprecated.log`).

**Files:**
- Modify: `lib/eztemplate/classes/eztemplateforfunction.php:110`
- Modify: `kernel/private/classes/clusterfilehandlers/ezdfsfilehandler.php:1046,1220,1236`
- Modify: `kernel/classes/ezscript.php:422-424`

**Interfaces:**
- Consumes: niente.
- Produces: `eZDFSFileHandler::delete()`, `fileMove()` e `move()` resettano `$this->_metaData = null`, così il `__get('metaData')` successivo chiama `loadMetaData()`.

- [x] **Step 1: Verificare le tre deprecazioni con PHP 8.3**

Run: `/Applications/MAMP/bin/php/php8.3.30/bin/php -d error_reporting=-1 -l lib/eztemplate/classes/eztemplateforfunction.php`
Expected: `Deprecated: Using ${var} in strings is deprecated` alla riga 110.

Run: `grep -n 'this->metaData = null' kernel/private/classes/clusterfilehandlers/ezdfsfilehandler.php`
Expected: tre righe (1046, 1220, 1236). Su PHP 8.2+ creano la proprietà dinamica `metaData`, che poi nasconde `__get`.

- [x] **Step 2: `eztemplateforfunction.php:110` — `${uniqid}` diventa `{$uniqid}`**

Le due occorrenze stanno nella stringa `$modifyLoopCounterCode`. Il codice PHP generato deve restare identico.

- [x] **Step 3: `ezdfsfilehandler.php` — `$this->metaData = null;` diventa `$this->_metaData = null;` nelle tre righe**

È la stessa correzione di Exponential. Cambia un comportamento anche su 7.4: dopo una cancellazione i metadati vengono ricaricati invece di restare `null` (Review Focus 1).

- [x] **Step 4: `ezscript.php` — `fputs` solo se il report è una stringa**

Il valore di `eZDebug::printReport( false, $webOutput, true, … )` va in una variabile e si chiama `fputs( STDERR, $report )` solo se `is_string( $report )`. `printReport` restituisce `null` quando il debug è disattivo.

- [x] **Step 5: Lint su 7.4 e 8.3**

Run: `for P in /Applications/MAMP/bin/php/php7.4.33/bin/php /Applications/MAMP/bin/php/php8.3.30/bin/php; do for f in lib/eztemplate/classes/eztemplateforfunction.php kernel/private/classes/clusterfilehandlers/ezdfsfilehandler.php kernel/classes/ezscript.php; do $P -d error_reporting=-1 -l $f; done; done`
Expected: sei righe `No syntax errors detected`, nessun `Deprecated`.

- [x] **Step 6: Verifica nell'ambiente di prova**

Run: `KERNEL_REF=HEAD docs/superpowers/plans/php8-testenv/setup.sh`, poi `docker exec cmsphp8-app-1 sh -c 'cd /var/www/html && : > var/log/deprecated.log && php bin/php/ezcache.php --clear-all && php bin/php/ezcache.php --clear-all --debug >/dev/null 2>&1; grep -c "kernel/\|lib/" var/log/deprecated.log'`
Expected: `0`.

- [x] **Step 7: Commit**

```bash
git add lib/eztemplate/classes/eztemplateforfunction.php kernel/private/classes/clusterfilehandlers/ezdfsfilehandler.php kernel/classes/ezscript.php
git commit -m "Fix: PHP 8.2 runtime deprecations in template for, DFS and ezscript"
```

**Esito (2026-11-12).** Fatto, con tre differenze rispetto ai passi:
- Il commit va fatto prima dello Step 6, perché `setup.sh` prende il kernel con `git archive` e non vede le modifiche non committate.
- Lo Step 6 ha trovato altre due fonti di deprecazioni, corrette nello stesso task: `eZURI::transformURI()` con `href` null (`fe8906f175`) e i campi non dichiarati delle sottoclassi di `eZPersistentObject` (`5b93eaf7ba`, stessa scelta di se7enx/Exponential). Le 9.210 righe di `OCClassExtraParameters` (estensione `ocsearchtools`) venivano da queste ultime.
- I controlli sono in `php8-testenv/runtime-checks.php`: `php docs/superpowers/plans/php8-testenv/runtime-checks.php` dalla radice del kernel, con 7.4 e con 8.3, deve stampare `ALL PASS`.

## Task 2: Controlli PHP 8 in CI

Ferma le regressioni: ogni PR deve passare il lint su 7.4 e 8.3, e PHPStan non deve trovare errori nuovi rispetto alla baseline.

**Files:**
- Create: `.github/workflows/php-compat.yml`
- Create: `phpstan.neon.dist`
- Create: `phpstan-baseline.neon`

**Interfaces:**
- Consumes: niente.
- Produces: il job `php-compat` (lint con matrice `7.4`, `8.3`; PHPStan) che i task successivi usano come verifica.

- [x] **Step 1: `phpstan.neon.dist`**

`level: 0`, `phpVersion: 80200`, `paths: [kernel, lib]`, `excludePaths: [*/tests/*]`, `scanDirectories: [extension]`, `includes: [phpstan-baseline.neon]`.

- [x] **Step 2: Generare la baseline**

Run: `vendor/bin/phpstan analyse -c phpstan.neon.dist --generate-baseline phpstan-baseline.neon`
Expected: baseline scritta, circa 760 errori, soprattutto `class.notFound` di zetacomponents non installato. Poi `vendor/bin/phpstan analyse -c phpstan.neon.dist` deve dare `[OK] No errors`.

- [x] **Step 3: Workflow `.github/workflows/php-compat.yml`**

Gira su `pull_request` e `push` verso `master` e `php8`. Il job `lint` usa la matrice `php: ['7.4', '8.3']` con `shivammathur/setup-php@v2` e lancia `find kernel lib extension bin cronjobs update -name '*.php' -not -path '*/tests/*' -print0 | xargs -0 -n1 php -l`. Il job `phpstan` usa PHP 8.3 e installa PHPStan con `composer global require phpstan/phpstan:^2.1`, perché le dipendenze del kernel non si installano senza `opencontent/ezjscore`. Fallisce se il lint stampa `error` o PHPStan trova errori fuori baseline.

- [x] **Step 4: Verifica che il job rilevi una regressione**

Su un branch temporaneo aggiungere `$x = "a"{0};` in un file di `lib/` e aprire una PR di prova.
Expected: il job `lint (8.3)` fallisce e `lint (7.4)` passa. Poi chiudere la PR e cancellare il branch.

- [x] **Step 5: Commit**

```bash
git add .github/workflows/php-compat.yml phpstan.neon.dist phpstan-baseline.neon
git commit -m "CI: lint on PHP 7.4/8.3 and PHPStan for PHP 8.2"
```

**Esito (2026-12-29).** Fatto, con queste differenze rispetto ai passi:
- PHPStan non mette in baseline gli errori "extends unknown class". Per questo PHPStan (fissato a `2.4.1`) e zetacomponents si installano da `.github/phpstan/composer.json`, e `phpstan.neon.dist` analizza anche `.github/phpstan/vendor/zetacomponents`. La baseline scende a 233 errori.
- In locale: `composer install -d .github/phpstan`, poi `.github/phpstan/vendor/bin/phpstan analyse --memory-limit=2G`.
- Lo Step 4 è stato fatto in locale invece che con una PR di prova: `"a"{0}` in due file di `lib/` fa fallire lo script di lint con 8.3, che elenca entrambi i file, e lo fa passare con 7.4. PHPStan trova una classe inesistente aggiunta apposta. Il primo giro reale del workflow è quello del push su `php8`.

## Task 3: Test d'uso del CMS su PHP 8.3

Il lint non vede gli errori a runtime. Si usa il CMS come farebbe una redazione e si registrano gli errori trovati.

**Files:**
- Modify: questo piano, sezione Fatto e un nuovo task per ogni errore trovato.

**Interfaces:**
- Consumes: l'ambiente `php8-testenv/` (Task 1, Step 6), con utente `admin` / `Php8-Test-2026!` (al primo accesso `ezmbpaex` imponeva di cambiare `changethispassword`, che ora rifiuta perché presente in un database di password violate).
- Produces: l'elenco degli errori a runtime, ciascuno con file e riga.

- [x] **Step 1: Azzerare i log**

Run: `docker exec cmsphp8-app-1 sh -c 'cd /var/www/html/var/log && for f in *.log; do : > $f; done'`

- [x] **Step 2: Percorsi da provare, in ordine**

1. Login al backend (`/backend/user/login`), poi logout.
2. Navigazione nell'albero dei contenuti e apertura di 5 nodi di classi diverse.
3. Modifica e pubblicazione di una notizia con immagine e testo ricco (ezoe).
4. Ricerca dal frontend e dal backend (Solr).
5. API: `http -a admin:changethispassword http://127.0.0.1:18080/api/openapi/novita/notizie Host:opencity.localtest.me`.
6. Cron: `docker exec cmsphp8-app-1 php runcronjobs.php -s backend`.
7. Con `EZINI_site__Session__Handler=ezpSessionHandlerDB` riavviare l'app e ripetere il punto 1 (Review Focus 4).

- [x] **Step 3: Raccogliere gli errori**

Run: `docker exec cmsphp8-app-1 sh -c 'cd /var/www/html/var/log && cat error.log warning.log deprecated.log' | grep -E 'PHP: E_|Fatal|Uncaught' | sort | uniq -c | sort -rn`, più `docker logs cmsphp8-app-1 2>&1 | grep 'PHP message'`.
Expected: nessun `Fatal` o `Uncaught`. Ogni riga che riguarda `kernel/` o `lib/` diventa un task in questo piano; quelle sulle estensioni vanno nella sezione Fuori da questo repo.

**Esito (2026-12-29).** Tutti i percorsi funzionano su PHP 8.3. Nel giro finale, su log puliti: nessun `Fatal` o `Uncaught`, nessuna riga del kernel e 403 deprecazioni dalle estensioni (elencate in Fuori da questo repo). Differenze rispetto ai passi:
- I due errori del kernel sono stati corretti dentro questo task, ciascuno con un controllo che prima falliva, invece di aprire task nuovi. I controlli sono in `php8-testenv/db-checks.php`, da lanciare nel container con `php db-checks.php`.
  - `ezpSessionHandlerDB::read()` restituiva `false` per una sessione nuova; da PHP 7.1 questo fa fallire `session_start()`, quindi la sessione non partiva mai e `/user/login` esauriva la memoria in `eZUserLoginHandler::checkUser()`. È rotto anche su 7.4 (`cdac240b57`).
  - `eZContentClass::dataMap()` aggiungeva elementi a un `DataMap` inizializzato a `false` (`a64e2c44fd`).
- L'ambiente di prova risponde su http, ma il CMS imposta `CookieSecure`: `compose-php8.yml` ora lo disattiva per la sessione e per `UserFormToken`.
- La pubblicazione da backend passa dal workflow `event_confirmpublish` (`ocgdprtools`), che chiede una conferma con il link `gdpr/confirmpublish/1/...`.
- Le immagini non vengono ridimensionate perché MinIO risponde 404 anche su file presenti nel volume copiato: è un problema della copia dei volumi dell'ambiente di prova, non di PHP (vedi Ambiente di prova).
- Il fatale intermittente `count(null)` in `openpa` all'avvio è tra le estensioni.

## Task 4: Flag di `htmlspecialchars` (dopo la decisione D1)

Da PHP 8.1 il default è `ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401`. Su 7.4 era `ENT_COMPAT | ENT_HTML401`. PHPCompatibility segnala 42 chiamate senza flag esplicito, fra kernel, `lib/` ed estensioni incluse (ezoe, ezjscore).

**Files:**
- Modify: i file elencati da `vendor/bin/phpcs --standard=PHPCompatibility --runtime-set testVersion 7.4-8.3 --sniffs=PHPCompatibility.ParameterValues.NewHTMLEntitiesFlagsDefault kernel lib extension`.

**Interfaces:**
- Consumes: decisione D1.
- Produces: output identico su 7.4 e 8.3.

- [x] **Step 1: Applicare il flag deciso a tutte le chiamate elencate**

Se D1 = "comportamento 7.4": `ENT_COMPAT | ENT_HTML401` come secondo argomento. Se D1 = "comportamento 8.1": `ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401`. Lo stesso vale per `htmlspecialchars_decode`, `html_entity_decode` e `get_html_translation_table`.

- [x] **Step 2: Verifica**

Run: il comando `phpcs` sopra.
Expected: `0 errors`. Poi Task 3, Step 2, punti 2 e 3, con un titolo che contiene `l'acqua "pura"`: il titolo nella pagina e nel feed RSS deve apparire identico su 7.4 e 8.3.

- [x] **Step 3: Commit**

```bash
git commit -am "Fix: explicit htmlspecialchars flags, same output on PHP 7.4 and 8"
```

**Esito (2026-12-30).** D1 = comportamento 7.4. Fatto, con queste differenze rispetto ai passi:

- Le 42 chiamate non bastavano. La pagina su 8.3 mostrava ancora `l&#039;acqua`: il codice PHP che `|wash` genera per i template compilati (`eztemplatestringoperator.php`, tipi `xhtml` ed `email`) e le funzioni di `TagList` che `simpletags` chiama per nome usavano ancora il default di 8.1. Phpcs non vede nessuno dei due casi perché la chiamata è dentro una stringa. Corretti in `b6174274e5`, con test in `runtime-checks.php` (punti 7–9) che falliscono su 8.3 prima della correzione e passano su 7.4 e 8.3 dopo.
- Il confronto con 7.4 è fatto sull'output atteso, non su un secondo ambiente: su 7.4 il default è `ENT_COMPAT | ENT_HTML401`, lo stesso flag che ora passiamo esplicitamente.
- Feed RSS non provato nell'ambiente di prova: non ci sono esportazioni RSS del kernel (`ezrss_export` vuota) e `ocrss` non ha handler configurati. Il titolo degli item di `ocrss` usa già `ENT_NOQUOTES`; le chiamate del kernel in `ezrssexport.php` sono fra le 42 corrette.

## Task 5: Pubblicazione del branch

- [x] **Step 1: Push** — fatto il 2026-11-04: `php8` pubblicato su `Opencontent/ezpublish-legacy`, dopo aver riscritto in inglese i messaggi dei nostri commit. I commit di Netgen hanno mantenuto i loro hash.
- [ ] **Step 2: PR `php8` → `master`** con il link a questo piano e all'analisi. Il merge in `master` va fatto solo dopo i Task 1–3 e dopo che il CMS su 7.4 è stato verificato con il kernel `php8` (boat e saasopenpa).
- [ ] **Step 3: Tag** `2020.1000.17` (o una nuova serie per PHP 8, vedi D6) e aggiornamento di `composer.lock` nel CMS.

---

## Fuori da questo repo

Ognuna di queste aree ha bisogno di un piano suo, nel repo che la contiene.

**Estensioni** (`gitlab.com/opencity-labs/ezpublish/*`), dal lint con PHP 8.3 di tutte le 58 estensioni:

- [ ] Fatale: `openpa/lib/Yaml/Unescaper.php:70` — sintassi `$s{$i}`
- [ ] Fatale: `ezflow/classes/ezflowajaxcontent.php:382` — sintassi `$s{$i}`
- [ ] Fatale: `ocmaintenance/classes/csv/csvrowset.php:127` — sintassi `$s{$i}`
- [ ] Fatale: `openpa/bin/php/change_password.php:28` — ternario annidato senza parentesi
- [ ] `continue` dentro `switch` (oggi equivale a `break`, probabile bug): `ezfind/classes/ezfezpsolrquerybuilder.php:939,1165,1730`, `ezodf/classes/ezooimport.php:660,673,686,714`, `occustomfind/classes/interface/OCCustomSearchableRepositoryAbstract.php:380`
- [ ] Return type: `openpa` (`OpenPADFSFileHandlerDFSAmazonFilterIterator::accept/current`), `ComposerLockParser\PackagesCollection::offsetSet`
- [ ] Parametro opzionale prima di uno obbligatorio: `cjw_newsletter` (`cjwnewsletteruser.php:222,271`, `cjwnewslettercsvparser.php:33`), `ezfind/classes/ezfezpsolrquerybuilder.php:589`, `ezpostgresqlcluster/clustering/dfs/ezpostsgresqlbackend.php:1372`, `oceditorialstuff/classes/oceditorialstuffpost.php:40`, `openpa_bootstrapitalia/modules/manifest.json/manifest.php:46`
- [ ] Fatale intermittente all'avvio del container: `openpa/classes/handlers/menu/tree.php:240` — `count()` su `null`. Il fetch `content/list` restituisce `null` quando nessuna classe del filtro viene risolta (su 7.4 il menu veniva salvato vuoto in silenzio); visto una volta su quattro riavvii
- [ ] Deprecazioni a runtime (Task 3): `ocopendata/classes/environments/default.php:35` (`str_replace` su `null`, 285 volte in un giro), `ocopendata/lib/ocopendata/src/Opencontent/Opendata/QueryLanguage/Parser/ArrayValue.php:18` (`trim` su `null`), return type di `Opencontent\QueryLanguage\Parser\Fragment` e `FragmentCollection`, `ocopenapi/classes/OpenApi/SchemaFactory/ClassAttributePropertyFactories/DateFactoryProvider.php:27` (`explode` su `null`), proprietà statica del trait `SchemaBuilderToolsTrait::$languageList`, `Serializable` in `ServiceCategoryOperationFactory` e `ServiceCategoryEndpointFactory` (`openpa_bootstrapitalia`)
- [ ] `htmlspecialchars` senza flag nelle estensioni (stesso problema del Task 4): per esempio `ocrss/classes/rsshandlers/base.php:236-238` (immagini nella descrizione degli item). Elenco completo con il comando phpcs del Task 4 lanciato sulle estensioni del CMS
- [ ] Lint esteso a saasopenpa: le estensioni legacy (ezsurvey, mugoobjectrelations, ngopengraph…) non sono nel CMS locale

Gli `Unterminated comment` sui file `*.ini.append.php` sono falsi positivi: eZ li legge come testo e non li carica mai come PHP.

**Repo CMS** (`cms/`):

- [ ] CMS-1: `docker/php-nginx/provision/entrypoint.d/20-php.sh` — `chown $EZ_USER.$EZ_USER_GROUP` diventa `$EZ_USER:$EZ_USER_GROUP` (7 righe). BusyBox 1.37 rifiuta la forma con il punto e il container si ferma.
- [ ] CMS-2: immagine base PHP 8.3 (`registry.gitlab.com/opencity-labs/sito-istituzionale/php-nginx`) con le stesse estensioni della 7.4. Su `webdevops/php-nginx:8.3-alpine` manca solo `rdkafka`. Serve anche la patch PHP2Shell (CVE-2026-109618/109619) per 8.3, o la verifica che 8.3.36 non ne abbia bisogno.
- [ ] CMS-3: `composer.json` — `"php": ">=7.4 <8.0"` diventa `"^7.4 || ^8.2"`, poi aggiornare il kernel al tag del Task 5 e rigenerare `composer.lock`.
- [ ] CMS-4: dipendenze di `vendor` su PHP 8.3: `composer why-not php 8.3` e `composer outdated --direct`.

## Decisioni aperte

| # | Decisione | Opzioni | Note |
| --- | --- | --- | --- |
| D1 | Flag di default di `htmlspecialchars` | **Deciso il 2026-12-30: comportamento 7.4** (`ENT_COMPAT`). Il passaggio a `ENT_QUOTES` sarà una modifica separata, da far approvare al CTO | Il secondo converte anche `'`, più sicuro, ma cambia l'output per tutti gli enti |
| D2 | Permesso obbligatorio su `ezjscnode` (Mugo #224) | Tenerlo fuori / reintrodurlo con la policy `ezjscore/call` per gli anonimi | Annullato in `f6349d0e6e`. Chiude chiamate AJAX anonime ai sottoalberi |
| D3 | Formato del log di `ezdebug` (Mugo #219: etichetta e messaggio sulla stessa riga) | Tenere / tornare al formato su due righe | Già nel branch. Va controllato se qualcuno analizza i log in automatico |
| D4 | PHPUnit | Restare a 4.8.36 / passare alla 10 come Netgen e aggiornare i test | 4.8 non gira su PHP 8 |
| D5 | Default di `data_text` in `ezcontentobject_attribute` | Nessuna modifica / migrazione Postgres equivalente alla `lovestack/4.sql` di Mugo | Il fix PHP 8 di ezmatrix è già arrivato con Netgen |
| D6 | Versione PHP di esercizio e numerazione dei tag | 8.2 / 8.3; continuare con `2020.1000.x` / nuova serie | Mugo dichiara <8.4 |

## Ambiente di prova PHP 8.3

`php8-testenv/setup.sh` crea un progetto Docker separato, `cmsphp8`, con queste caratteristiche:
- **Codice:** `html/` del CMS con sopra il kernel `KERNEL_REF` (default `php8`).
- **Immagine:** `webdevops/php-nginx:8.3-alpine` più `rdkafka` e gli script di avvio del CMS.
- **Dati:** copie dei volumi `cms_*` in `cmsphp8_*`, quindi l'installazione locale non viene toccata.
- **Accesso:** `127.0.0.1:18080`, senza Traefik né Varnish, con l'installer spento.

```bash
docs/superpowers/plans/php8-testenv/setup.sh        # crea e avvia
curl -H 'Host: opencity.localtest.me' http://127.0.0.1:18080/
docs/superpowers/plans/php8-testenv/setup.sh down   # spegne
docker volume rm cmsphp8_pgdata cmsphp8_dfs cmsphp8_miniodata cmsphp8_solrdata   # per ripartire da una copia nuova
```

Lo stack `cms` deve essere spento mentre si copiano i volumi. Gli errori `CREATE TABLE … already exists` nei log vengono dallo step dello schema base, che riparte su un database già installato, e non dipendono da PHP.

Altre cose da sapere:
- **Cookie:** il CMS imposta `CookieSecure`, ma lo stack risponde su http; `compose-php8.yml` lo disattiva con `EZINI_site__Session__CookieSecure` e `EZINI_site__UserFormToken__CookieSecure`.
- **Immagini:** MinIO risponde 404 anche su oggetti presenti nel volume `cmsphp8_miniodata`, quindi le varianti delle immagini non si generano. Probabilmente la copia con `cp -a` dei file di MinIO non basta; da verificare con `mc mirror` tra i due bucket.
- **Controlli:** `php8-testenv/runtime-checks.php` gira fuori dal container (7.4 e 8.3), `php8-testenv/db-checks.php` dentro il container, dalla radice di eZ.

## Riferimenti

- Analisi della base: <https://claude.ai/artifact/7cmgiu2j6UoLcWqQprsXWw>
- [netgen/ezpublish-legacy@ibexa-support](https://github.com/netgen/ezpublish-legacy/tree/ibexa-support) — base dei fix PHP 8
- [mugoweb/ezpublish-legacy](https://github.com/mugoweb/ezpublish-legacy) — fonte dei cherry-pick
- [se7enxweb/exponential](https://github.com/se7enxweb/exponential) — catalogo di fix (es. `_metaData`, `session_module_name`)
- Fork scaricati in locale per i confronti: `refs/cmp/{netgen,mugo,se7enx,ezsys,occoop}`
