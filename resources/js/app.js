import { marked } from 'marked';
import DOMPurify from 'dompurify';

const $ = (id) => document.getElementById(id);
const endpoint = document.body.dataset.endpoint;
const csrf = document.querySelector('meta[name="csrf-token"]').content;

const STORAGE_KEY = 'assistant-ia-chats';
const MAX_FILE_CHARS = 15000; // tous fichiers d'un message confondus
const MAX_MESSAGE_CHARS = 30000;
const MAX_HISTORY_CHARS = 24000; // pour rester dans les limites des offres gratuites

let chats = load();
let current = null; // discussion affichée
let files = [];
let controller = null; // non nul pendant une réponse

function load() {
    try {
        return JSON.parse(localStorage.getItem(STORAGE_KEY)) || [];
    } catch {
        return [];
    }
}

function save() {
    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(chats.slice(0, 30)));
    } catch {
        // Stockage plein ou désactivé : la discussion reste en mémoire.
    }
}

function element(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    return node;
}

function action(label, onClick) {
    const button = element('button', 'action', label);
    button.type = 'button';
    button.addEventListener('click', onClick);
    return button;
}

// Le texte de l'IA est toujours nettoyé avant d'être affiché comme HTML.
function markdown(text) {
    return DOMPurify.sanitize(marked.parse(text), { FORBID_TAGS: ['img', 'form', 'input', 'button', 'style'] });
}

function scrollDown() {
    $('scroller').scrollTop = $('scroller').scrollHeight;
}

function bubble(message) {
    const node = element('div', `message ${message.role}`);
    if (message.role === 'user') {
        node.textContent = message.text ?? message.content;
        (message.files || []).forEach((name) => node.append(element('small', '', `📎 ${name}`)));
    } else {
        node.innerHTML = markdown(message.content);
        node.append(action('Copier', (event) => {
            navigator.clipboard?.writeText(message.content);
            event.target.textContent = 'Copié';
        }));
    }
    return node;
}

function render() {
    $('messages').replaceChildren(...(current?.messages || []).map(bubble));
    $('welcome').hidden = Boolean(current?.messages.length);

    // Dernier message resté sans réponse (erreur ou arrêt) : proposer de réessayer.
    if (!controller && current?.messages.at(-1)?.role === 'user') {
        const retry = element('div', 'message assistant');
        retry.append(action('↻ Réessayer', () => answer(current)));
        $('messages').append(retry);
    }

    $('history').replaceChildren(...chats.map((chat) => {
        const row = element('div', chat === current ? 'active' : '');
        const open = action(chat.title, () => {
            current = chat;
            $('sidebar').classList.remove('shown');
            render();
            scrollDown();
        });
        open.className = 'open';
        const remove = action('×', () => {
            if (!confirm('Supprimer cette discussion ?')) return;
            chats = chats.filter((c) => c !== chat);
            if (current === chat) current = null;
            save();
            render();
        });
        remove.className = 'delete';
        remove.ariaLabel = 'Supprimer la discussion';
        row.append(open, remove);
        return row;
    }));
}

function setBusy(busy) {
    $('send').textContent = busy ? '■' : '↑';
    $('send').ariaLabel = busy ? 'Arrêter' : 'Envoyer';
    $('new-chat').disabled = busy;
    $('history').inert = busy;
}

// Garde les messages les plus récents ; l'échange doit commencer par la personne.
function recentMessages(chat) {
    const kept = [];
    let size = 0;
    for (const { role, content } of [...chat.messages].reverse()) {
        size += content.length;
        if (kept.length && (size > MAX_HISTORY_CHARS || kept.length >= 40)) break;
        kept.unshift({ role, content: content.slice(0, MAX_MESSAGE_CHARS) });
    }
    while (kept[0]?.role === 'assistant') kept.shift();
    return kept;
}

async function answer(chat) {
    controller = new AbortController();
    setBusy(true);
    render();

    const node = element('div', 'message assistant');
    node.append(element('span', 'typing'));
    $('messages').append(node);
    scrollDown();

    let reply = '';
    let problem = '';

    try {
        const response = await fetch(endpoint, {
            method: 'POST',
            signal: controller.signal,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ messages: recentMessages(chat) }),
        });

        if (!response.ok) {
            const body = await response.json().catch(() => ({}));
            if (response.status === 419) throw new Error('La page a expiré : recharge-la.');
            if (response.status === 429) throw new Error('Trop de messages. Patiente un peu puis réessaie.');
            throw new Error(body.message || `Erreur ${response.status}`);
        }

        const reader = response.body.pipeThrough(new TextDecoderStream()).getReader();
        let buffer = '';
        let done = false;

        while (true) {
            const chunk = await reader.read();
            if (chunk.done) break;
            buffer += chunk.value;
            const events = buffer.split('\n\n');
            buffer = events.pop();

            for (const event of events) {
                if (!event.startsWith('data: ')) continue;
                const data = JSON.parse(event.slice(6));
                if (data.error) problem = data.error;
                if (data.done) done = true;
                if (data.text) {
                    const atBottom = $('scroller').scrollHeight - $('scroller').scrollTop - $('scroller').clientHeight < 80;
                    reply += data.text;
                    node.innerHTML = markdown(reply);
                    if (atBottom) scrollDown();
                }
            }
        }

        if (!done && !problem) problem = 'La réponse a été interrompue.';
    } catch (error) {
        if (error.name !== 'AbortError') {
            problem = error instanceof TypeError ? 'Connexion au serveur impossible.' : error.message;
        }
    }

    controller = null;
    setBusy(false);

    if (reply) chat.messages.push({ role: 'assistant', content: reply });
    save();
    render();

    if (problem) {
        const error = element('div', 'message assistant');
        error.append(element('p', 'error', problem));
        $('messages').insertBefore(error, reply ? null : $('messages').lastChild);
    }
    scrollDown();
}

function send() {
    const text = $('input').value.trim();
    if (!text && !files.length) return;

    const content = [text, ...files.map((f) => `--- Fichier : ${f.name} ---\n${f.text}`)].filter(Boolean).join('\n\n');
    if (content.length > MAX_MESSAGE_CHARS) {
        $('status').textContent = 'Message trop long : raccourcis-le.';
        return;
    }

    if (!current) {
        current = { title: (text || files[0].name).slice(0, 40), messages: [] };
        chats.unshift(current);
    }
    current.messages.push({ role: 'user', content, text, files: files.map((f) => f.name) });

    files = [];
    renderFiles();
    $('input').value = '';
    resize();
    save();
    answer(current);
}

function renderFiles() {
    $('files').replaceChildren(...files.map((file) => {
        const chip = action(`📎 ${file.name} ×`, () => {
            files = files.filter((f) => f !== file);
            renderFiles();
        });
        chip.className = '';
        return chip;
    }));
}

function resize() {
    $('input').style.height = 'auto';
    $('input').style.height = `${$('input').scrollHeight}px`;
}

$('file').addEventListener('change', async (event) => {
    for (const file of event.target.files) {
        const text = file.size < 200_000 ? await file.text() : null;
        const used = files.reduce((total, f) => total + f.text.length, 0);
        if (text === null || used + text.length > MAX_FILE_CHARS) {
            $('status').textContent = `${file.name} est trop volumineux (15 000 caractères maximum au total).`;
        } else if (text.includes('\0')) {
            $('status').textContent = `${file.name} n'est pas un fichier texte.`;
        } else {
            files.push({ name: file.name, text });
        }
    }
    event.target.value = '';
    renderFiles();
});

$('composer').addEventListener('submit', (event) => {
    event.preventDefault();
    if (controller) controller.abort();
    else send();
});

$('input').addEventListener('input', resize);
$('input').addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        if (!controller) send();
    }
});

$('new-chat').addEventListener('click', () => {
    current = null;
    $('sidebar').classList.remove('shown');
    render();
    $('input').focus();
});

$('menu').addEventListener('click', () => $('sidebar').classList.toggle('shown'));
$('scroller').addEventListener('click', () => $('sidebar').classList.remove('shown'));

document.querySelectorAll('[data-prompt]').forEach((button) => button.addEventListener('click', () => {
    $('input').value = button.dataset.prompt;
    resize();
    $('input').focus();
}));

render();
