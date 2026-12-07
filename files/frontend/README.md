# RepairLab — front

Ce dossier contient **tout ce que l'utilisateur voit** : les pages et leur style. Les règles métier, l'accès à la base et l'API sont dans le [back](../backend/README.md).

```text
files/frontend/
├── templates/            les pages (gabarits PHP)
│   ├── layout/
│   │   ├── header.php    en-tête commun : <head>, feuille de style, menu selon le rôle, connexion / déconnexion
│   │   └── footer.php    pied de page commun
│   ├── home.php          catalogue des équipements (cartes + filtres)
│   ├── equipement.php    fiche d'un équipement : réservation, signalement, créneaux pris
│   ├── login.php         connexion
│   ├── mon-espace.php    espace personnel : réservations et incidents (filtres en JavaScript)
│   ├── espace.php        tableau de bord technicien
│   └── incident.php      détail d'un incident : actions technicien, interventions, historique
└── assets/
    └── css/app.css       la feuille de style unique (pas de framework)
```

## Comment le front et le back se parlent

1. Le navigateur demande une page, par exemple `/equipements`.
2. Le back (contrôleur, puis service et repository) prépare les données.
3. `ViewRenderer` (dans le back) inclut le gabarit de `templates/` avec ces données. Il fournit aussi à chaque page `$currentUser` (l'utilisateur connecté) et `$layoutCsrf`, utilisés par l'en-tête.
4. La page HTML renvoyée charge `/assets/css/app.css`. Avec `composer serve`, c'est `files/backend/public/router.php` qui sert ce fichier depuis `assets/`.

Les formulaires envoient leurs données au back (`POST`), avec le jeton `csrf`.

## Règles pour écrire une page

- Commencer par définir `$pageTitle` et `$activeNav` (`'catalogue'`, `'espace'`, `'technicien'`, `'login'` ou `''`), puis `require __DIR__ . '/layout/header.php';`. Finir par `require __DIR__ . '/layout/footer.php';`.
- Pas de `<style>` dans les pages : toutes les classes sont dans `assets/css/app.css`. Les principales sont :
  - mise en page : `.card`, `.grid`, `.grid-2`, `.page-head`, `.section-head` ;
  - boutons : `.btn`, `.btn-secondary`, `.btn-ghost`, `.btn-danger`, `.btn-small` ;
  - messages : `.error`, `.success`, `.info` ;
  - badges : `.badge`, avec `.badge-ok`, `.badge-hs`, `.badge-attention`, `.badge-info`, `.badge-neutre`, ainsi que `.badge-panne` ;
  - tableaux et données : `.table-wrap` autour des tableaux, `dl.details` pour une liste d'informations.
- Toute donnée affichée passe par `$e()` (échappement HTML) pour éviter le XSS.
- Une page n'applique aucune règle métier : elle affiche ce que le back lui donne. Les refus (droits, panne, créneau…) viennent du back.
