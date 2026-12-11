<?php

declare(strict_types=1);

/**
 * Outil de base de données RepairLab (ligne de commande).
 *
 *   php bin/db.php rebuild [--database=NOM] [--yes]
 *       Crée la base si besoin puis rejoue database/01 à 05 (schéma, jeu d'essai, procédure,
 *       triggers, vues) et vérifie le résultat. Fonctionne en PHP seul (PDO), sans client mysql.
 *
 *   php bin/db.php backup [--database=NOM] [--output=FICHIER]
 *       Sauvegarde complète avec mysqldump (tables, données, procédure, triggers, vues),
 *       par défaut dans database/backups/NOM_AAAAMMJJ_HHMMSS.sql.
 *
 *   php bin/db.php restore FICHIER [--database=NOM] [--yes]
 *       Recharge une sauvegarde avec le client mysql. Sous un autre nom que la base d'origine,
 *       les références à l'ancienne base (définitions des vues) sont remplacées.
 *
 * La connexion vient du .env (comme l'application). --database permet de viser une autre base,
 * par exemple une base de test. Toute commande qui écrase une base contenant déjà des tables
 * exige --yes. Le mot de passe est passé à mysqldump / mysql par la variable MYSQL_PWD,
 * jamais sur la ligne de commande. Les outils mysql sont cherchés dans MYSQL_BIN (dossier),
 * puis dans le PATH, puis dans les dossiers habituels de MAMP.
 */

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->safeLoad();
$settings = require $root . '/config/settings.php';
$db = $settings['database'];

const SCRIPTS = ['01_schema.sql', '02_seed.sql', '03_procedures.sql', '04_triggers.sql', '05_views.sql'];

function sortir(string $message, int $code = 1): never
{
    fwrite($code === 0 ? STDOUT : STDERR, $message . PHP_EOL);
    exit($code);
}

/** @return array{0: string, 1: array<string, string|bool>, 2: list<string>} commande, options, arguments */
function lireArguments(array $argv): array
{
    $commande = $argv[1] ?? '';
    $options = [];
    $arguments = [];
    foreach (array_slice($argv, 2) as $arg) {
        if (preg_match('/^--([a-z]+)(?:=(.*))?$/', $arg, $m)) {
            $options[$m[1]] = $m[2] ?? true;
        } else {
            $arguments[] = $arg;
        }
    }

    return [$commande, $options, $arguments];
}

function nomBase(array $options, array $db): string
{
    $nom = (string) ($options['database'] ?? $db['database']);
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $nom)) {
        sortir("Nom de base invalide : lettres, chiffres et _ uniquement.");
    }

    return $nom;
}

/** Connexion au serveur, sans base sélectionnée. */
function connexion(array $db): PDO
{
    try {
        return new PDO(
            sprintf('mysql:host=%s;port=%d;charset=%s', $db['host'], (int) $db['port'], $db['charset']),
            (string) $db['username'],
            (string) $db['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    } catch (PDOException $e) {
        sortir('Connexion à MySQL impossible : ' . $e->getMessage() . PHP_EOL . 'MySQL (MAMP) est-il démarré ? Le .env est-il correct ?');
    }
}

function nombreDeTables(PDO $pdo, string $base): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?');
    $stmt->execute([$base]);

    return (int) $stmt->fetchColumn();
}

function exigerConfirmation(PDO $pdo, string $base, array $options, string $action): void
{
    $tables = nombreDeTables($pdo, $base);
    if ($tables > 0 && !isset($options['yes'])) {
        sortir("La base « $base » contient déjà $tables table(s) : $action effacera son contenu." . PHP_EOL
            . "Faites d'abord une sauvegarde (composer db:backup), puis relancez avec --yes pour confirmer.");
    }
}

/**
 * Découpe un script SQL en instructions, en gérant la commande DELIMITER du client mysql
 * (utilisée pour la procédure et les triggers). Une instruction se termine quand une ligne
 * se termine par le délimiteur courant ; les lignes de commentaire seules sont ignorées.
 *
 * @return list<string>
 */
function decouperSql(string $sql): array
{
    $instructions = [];
    $delimiteur = ';';
    $tampon = '';

    foreach (preg_split('/\R/', $sql) as $ligne) {
        $nette = trim($ligne);
        if (preg_match('/^DELIMITER\s+(\S+)$/i', $nette, $m)) {
            $delimiteur = $m[1];
            continue;
        }
        if ($tampon === '' && ($nette === '' || str_starts_with($nette, '--'))) {
            continue;
        }
        $tampon .= $ligne . "\n";
        if (str_ends_with($nette, $delimiteur)) {
            $instruction = trim($tampon);
            $instruction = trim(substr($instruction, 0, -strlen($delimiteur)));
            if ($instruction !== '') {
                $instructions[] = $instruction;
            }
            $tampon = '';
        }
    }
    if (trim($tampon) !== '') {
        $instructions[] = trim($tampon);
    }

    return $instructions;
}

/** Vérifie que la base reconstruite contient bien ce que les scripts créent. */
function verifier(PDO $pdo, string $base): bool
{
    $compte = static function (string $sql) use ($pdo, $base): int {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$base]);

        return (int) $stmt->fetchColumn();
    };
    $controles = [
        'Tables (11 attendues)' => [$compte("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'"), 11],
        'Vues (2 attendues)' => [$compte('SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?'), 2],
        'Procédure sp_creer_reservation' => [$compte("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ? AND ROUTINE_NAME = 'sp_creer_reservation'"), 1],
        'Triggers (2 attendus)' => [$compte('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?'), 2],
    ];
    $ok = true;
    foreach ($controles as $libelle => [$obtenu, $attendu]) {
        $bon = $obtenu === $attendu;
        $ok = $ok && $bon;
        echo ($bon ? '  [OK]     ' : '  [ERREUR] ') . "$libelle : $obtenu" . PHP_EOL;
    }
    // Une vue ne doit lire que les tables de sa propre base (piège d'une sauvegarde restaurée sous un autre nom).
    $autres = array_diff($pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN), [$base]);
    $stmt = $pdo->prepare('SELECT TABLE_NAME, VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?');
    $stmt->execute([$base]);
    $vuesExternes = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $vue) {
        foreach ($autres as $autre) {
            if (str_contains((string) $vue['VIEW_DEFINITION'], '`' . $autre . '`.')) {
                $vuesExternes[] = $vue['TABLE_NAME'] . ' -> ' . $autre;
            }
        }
    }
    $ok = $ok && $vuesExternes === [];
    echo ($vuesExternes === [] ? '  [OK]     ' : '  [ERREUR] ') . 'Vues limitées à la base ' . $base
        . ($vuesExternes === [] ? '' : ' (lisent une autre base : ' . implode(', ', $vuesExternes) . ')') . PHP_EOL;
    foreach (['UTILISATEUR', 'EQUIPEMENT', 'RESERVATION', 'INCIDENT', 'INTERVENTION'] as $table) {
        $n = (int) $pdo->query("SELECT COUNT(*) FROM `$base`.`$table`")->fetchColumn();
        $ok = $ok && $n > 0;
        echo ($n > 0 ? '  [OK]     ' : '  [ERREUR] ') . "Jeu d'essai $table : $n ligne(s)" . PHP_EOL;
    }

    return $ok;
}

function rebuild(array $db, array $options, string $root): void
{
    $base = nomBase($options, $db);
    $pdo = connexion($db);
    exigerConfirmation($pdo, $base, $options, 'la reconstruction');

    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$base` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$base`");
    // Les vues peuvent dépendre de tables supprimées par 01_schema.sql : on les retire d'abord.
    foreach ($pdo->query("SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = " . $pdo->quote($base))->fetchAll(PDO::FETCH_COLUMN) as $vue) {
        $pdo->exec("DROP VIEW IF EXISTS `$vue`");
    }

    echo "Reconstruction de la base « $base »" . PHP_EOL;
    foreach (SCRIPTS as $script) {
        $chemin = $root . '/database/' . $script;
        $instructions = decouperSql((string) file_get_contents($chemin));
        foreach ($instructions as $i => $instruction) {
            try {
                $pdo->exec($instruction);
            } catch (PDOException $e) {
                sortir("Erreur dans $script (instruction " . ($i + 1) . ') : ' . $e->getMessage() . PHP_EOL . mb_substr($instruction, 0, 300));
            }
        }
        echo "  $script : " . count($instructions) . ' instruction(s)' . PHP_EOL;
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

    echo 'Vérification' . PHP_EOL;
    verifier($pdo, $base)
        ? sortir("Base « $base » reconstruite et vérifiée.", 0)
        : sortir("La base « $base » a été reconstruite mais la vérification a échoué.");
}

function outilMysql(string $nom): string
{
    $exe = PHP_OS_FAMILY === 'Windows' ? "$nom.exe" : $nom;
    $dossiers = array_filter([
        getenv('MYSQL_BIN') ?: null,
        ...explode(PATH_SEPARATOR, (string) getenv('PATH')),
        'C:\\MAMP\\bin\\mysql\\bin',
        '/Applications/MAMP/Library/bin',
    ]);
    foreach ($dossiers as $dossier) {
        $chemin = rtrim($dossier, '\\/') . DIRECTORY_SEPARATOR . $exe;
        if (is_file($chemin)) {
            return $chemin;
        }
    }
    sortir("Outil « $nom » introuvable. Indiquez son dossier dans la variable MYSQL_BIN (ex. C:\\MAMP\\bin\\mysql\\bin).");
}

/** Lance mysqldump ou mysql, le mot de passe passant par MYSQL_PWD ; $entree = fichier lu sur stdin. */
function lancer(array $commande, array $db, ?string $entree = null): int
{
    $env = getenv();
    $env['MYSQL_PWD'] = (string) $db['password'];
    $descripteurs = [
        0 => $entree !== null ? ['file', $entree, 'r'] : ['pipe', 'r'],
        1 => STDOUT,
        2 => STDERR,
    ];
    $process = proc_open($commande, $descripteurs, $pipes, null, $env);
    if (!is_resource($process)) {
        sortir('Impossible de lancer ' . $commande[0]);
    }

    return proc_close($process);
}

function connexionCli(array $db): array
{
    return ['--host=' . $db['host'], '--port=' . (int) $db['port'], '--user=' . $db['username'], '--default-character-set=utf8mb4'];
}

function backup(array $db, array $options, string $root): void
{
    $base = nomBase($options, $db);
    $sortie = isset($options['output']) && is_string($options['output'])
        ? $options['output']
        : $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . $base . '_' . date('Ymd_His') . '.sql';
    if (!is_dir(dirname($sortie)) && !mkdir(dirname($sortie), 0775, true)) {
        sortir('Impossible de créer le dossier ' . dirname($sortie));
    }

    $code = lancer([
        outilMysql('mysqldump'), ...connexionCli($db),
        '--single-transaction', '--routines', '--triggers', '--add-drop-table',
        '--result-file=' . $sortie, $base,
    ], $db);
    if ($code !== 0 || !is_file($sortie) || filesize($sortie) === 0) {
        sortir("Échec de la sauvegarde (code $code).");
    }
    sortir("Sauvegarde de « $base » écrite dans $sortie (" . round(filesize($sortie) / 1024) . ' Ko).', 0);
}

/** Nom de la base sauvegardée, lu dans l'en-tête de mysqldump (« -- Host: ...    Database: NOM »). */
function baseDOrigine(string $fichier): ?string
{
    $entete = (string) file_get_contents($fichier, false, null, 0, 2000);

    return preg_match('/^-- Host: .*Database: ([A-Za-z0-9_]{1,64})\s*$/m', $entete, $m) ? $m[1] : null;
}

function restore(array $db, array $options, array $arguments): void
{
    $fichier = $arguments[0] ?? sortir('Indiquez le fichier à restaurer : php bin/db.php restore FICHIER [--database=NOM] [--yes]');
    if (!is_file($fichier)) {
        sortir("Fichier introuvable : $fichier");
    }
    $base = nomBase($options, $db);
    $pdo = connexion($db);
    exigerConfirmation($pdo, $base, $options, 'la restauration');
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$base` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    // mysqldump (MySQL 5.7) écrit le nom de la base d'origine dans la définition des vues
    // (`bts_web`.`incident`...). Restaurée sous un autre nom, la base aurait des vues qui lisent
    // encore l'ancienne base : on remplace donc ce nom dans une copie temporaire du fichier.
    $source = baseDOrigine($fichier);
    $aCharger = $fichier;
    if ($source !== null && $source !== $base) {
        $aCharger = tempnam(sys_get_temp_dir(), 'restore_');
        $sql = str_replace('`' . $source . '`.', '`' . $base . '`.', (string) file_get_contents($fichier));
        file_put_contents($aCharger, $sql);
        echo "Sauvegarde de « $source » restaurée sous le nom « $base » : références à « $source » remplacées." . PHP_EOL;
    }

    $code = lancer([outilMysql('mysql'), ...connexionCli($db), $base], $db, $aCharger);
    if ($aCharger !== $fichier) {
        unlink($aCharger);
    }
    if ($code !== 0) {
        sortir("Échec de la restauration (code $code).");
    }
    echo "Restauration de « $base » terminée. Vérification" . PHP_EOL;
    verifier($pdo, $base) ? sortir('Base restaurée et vérifiée.', 0) : sortir('Base restaurée, mais la vérification a échoué.');
}

[$commande, $options, $arguments] = lireArguments($argv);

match ($commande) {
    'rebuild' => rebuild($db, $options, $root),
    'backup' => backup($db, $options, $root),
    'restore' => restore($db, $options, $arguments),
    default => sortir("Commandes : rebuild [--database=NOM] [--yes] | backup [--database=NOM] [--output=FICHIER] | restore FICHIER [--database=NOM] [--yes]"),
};
