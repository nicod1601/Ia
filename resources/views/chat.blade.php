<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Assistant IA</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-endpoint="{{ route('chat.send', [], false) }}">
    <div class="app">
        <aside id="sidebar" class="sidebar">
            <div class="brand"><span class="orb"></span> Assistant IA</div>
            <button type="button" id="new-chat" class="new-chat">+ Nouvelle discussion</button>
            <nav id="history" class="history" aria-label="Discussions"></nav>
            <p class="note">Modèle : {{ $model }}<br>L'historique reste dans ce navigateur.</p>
        </aside>

        <main class="main">
            <header class="topbar">
                <button type="button" id="menu" class="menu" aria-label="Afficher les discussions">☰</button>
                <span class="orb"></span> Assistant IA
            </header>

            @unless ($configured)
                <div class="banner">Il manque la clé d'API. Ajoute <code>AI_API_KEY</code> dans le fichier <code>.env</code>, puis recharge la page.</div>
            @endunless

            <div id="scroller" class="scroller">
                <section id="welcome" class="welcome">
                    <span class="orb big"></span>
                    <h1>Comment puis-je t'aider&nbsp;?</h1>
                    <p>Pose une question, colle des informations ou joins un fichier texte.</p>
                    <div class="suggestions">
                        <button type="button" data-prompt="Explique-moi simplement ce qu'est une API.">Expliquer une notion</button>
                        <button type="button" data-prompt="Aide-moi à organiser ma semaine. Pose-moi d'abord quelques questions.">Organiser ma semaine</button>
                        <button type="button" data-prompt="Résume le texte suivant en 5 points :&#10;&#10;">Résumer un texte</button>
                        <button type="button" data-prompt="Aide-moi à corriger ce code :&#10;&#10;">Corriger du code</button>
                    </div>
                </section>
                <div id="messages" class="messages" aria-live="polite"></div>
            </div>

            <form id="composer" class="composer">
                <div id="files" class="files"></div>
                <div class="box">
                    <label class="icon" title="Joindre un fichier texte">
                        📎<input type="file" id="file" multiple hidden
                                 accept=".txt,.md,.csv,.json,.xml,.html,.css,.js,.ts,.php,.py,.java,.c,.cpp,.sql,.log,.yml,.yaml">
                    </label>
                    <textarea id="input" rows="1" placeholder="Écris ton message…" aria-label="Ton message"></textarea>
                    <button type="submit" id="send" class="send" aria-label="Envoyer">↑</button>
                </div>
                <p id="status" class="status" role="status">Entrée pour envoyer, Maj + Entrée pour aller à la ligne. L'IA peut se tromper.</p>
            </form>
        </main>
    </div>
</body>
</html>
