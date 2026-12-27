# Assistant IA

Un site de discussion avec une IA, construit avec Laravel : réponses affichées en direct,
fichiers texte joints, plusieurs discussions, thème clair ou sombre, version mobile.

## Ce qu'il faut

- PHP **8.4.1 ou plus** (exigé par `composer.lock`), avec SQLite
- Composer
- Node.js 22.12 ou plus

## Installer l'IA (Ollama)

Sur Linux :

```sh
curl -fsSL https://ollama.com/install.sh | sh
ollama pull gemma3:4b
ollama run gemma3:4b   # pour l'essayer, /bye pour quitter
```

Sur Windows ou Mac, télécharge l'application sur https://ollama.com/download, puis lance les deux dernières commandes.

`gemma3:4b` pèse environ 3,4 Go et vise une machine avec 8 Go de RAM.

## Installer le site

```sh
composer setup
php artisan serve
```

Le site est sur http://localhost:8000. Aucune clé n'est nécessaire.

Si Ollama tourne sur une autre machine que le site, change `AI_BASE_URL` dans `.env`
et mets une valeur quelconque dans `AI_API_KEY` (le site en exige une hors de `localhost`).
N'expose jamais le port 11434 sur Internet.

## Changer de modèle

`ollama pull <nom>`, puis mets ce nom dans `AI_MODEL`.
Tu peux aussi changer le comportement de l'assistant avec `AI_SYSTEM_PROMPT="..."`.

## Bon à savoir

- Ne publie jamais ton fichier `.env`.
- L'historique est enregistré dans le navigateur, pas sur le serveur.
- Avec Ollama en local, les messages et fichiers restent sur ta machine.
- Il n'y a pas de comptes utilisateurs. Avant de mettre le site en ligne, ajoute une connexion
  (sinon n'importe qui peut utiliser ton serveur) et mets `APP_DEBUG=false`.

## Tests

```sh
php artisan test
```
