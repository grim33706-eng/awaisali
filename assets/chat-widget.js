/*!
 * Portfolio AI Assistant: floating chat widget.
 *
 * Include on any page:
 *   <link rel="stylesheet" href="assets/chat-widget.css">
 *   <script>window.PORTFOLIO_CHAT = { apiBase: 'api/' };</script>   (optional)
 *   <script src="assets/chat-widget.js" defer></script>
 *
 * Online mode: talks to api/portfolio-chat.php (Claude, tool calling, MySQL).
 * Offline mode: when the API isn't reachable (e.g. on GitHub Pages) it answers
 * from data/knowledge.json with simple matching and says it's in basic mode.
 */
(() => {
  'use strict';
  if (window.PortfolioChat) return;

  const CFG = Object.assign({
    apiBase: 'api/',
    knowledgeUrl: 'data/knowledge.json',
    assistantName: 'Portfolio AI Assistant',
    initials: 'AA',
    welcome: "Hi there! 👋 Welcome to my portfolio. I'm your AI assistant. I can tell you about my skills, projects, technologies, services, and help you understand how I can bring your ideas to life. What would you like to know?",
    quickQuestions: [
      'What skills do you have?',
      'Show me your projects.',
      'What services do you offer?',
      'I want to build a website.',
      'How long will my project take?',
      'How can I contact you?',
    ],
    tooltip: 'Hi! 👋 Have a question or a project idea? Ask my AI assistant.',
    tooltipDelay: 6000,
  }, window.PORTFOLIO_CHAT || {});

  const API = CFG.apiBase.replace(/\/?$/, '/');
  const KEY_SESSION = 'pchat.session';
  const KEY_LOG = 'pchat.log';
  const KEY_TIP = 'pchat.tip';
  const store = (() => { try { sessionStorage.setItem('pchat.t', '1'); sessionStorage.removeItem('pchat.t'); return sessionStorage; } catch (_) { return null; } })();
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  let online = false;
  let busy = false;
  let knowledge = null;
  let log = [];
  let session = store ? store.getItem(KEY_SESSION) : null;

  /* ------------------------------------------------------------ robot face */
  // One SVG face used for the launcher, the header and the message avatars.
  // Blinking, glancing and the thinking/happy expressions are all done in CSS.
  const robot = (cls = '') => `<svg viewBox="0 0 48 48" class="rb ${cls}" aria-hidden="true" focusable="false">
    <g class="rb__head">
      <path class="rb__stem" d="M24 6.5v4.5"/>
      <circle class="rb__ant" cx="24" cy="5" r="2.6"/>
      <rect class="rb__ear" x="3.6" y="21" width="4.4" height="10" rx="2.2"/>
      <rect class="rb__ear" x="40" y="21" width="4.4" height="10" rx="2.2"/>
      <rect class="rb__shell" x="7.5" y="11" width="33" height="29" rx="11"/>
      <rect class="rb__visor" x="11.5" y="16.5" width="25" height="15" rx="7.5"/>
      <g class="rb__look"><g class="rb__eyes">
        <rect class="rb__eye" x="16.3" y="20.6" width="5" height="7" rx="2.5"/>
        <rect class="rb__eye" x="26.7" y="20.6" width="5" height="7" rx="2.5"/>
      </g></g>
      <rect class="rb__mouth" x="20" y="34.4" width="8" height="2" rx="1"/>
    </g>
  </svg>`;

  /* ------------------------------------------------------------------ icons */
  const ICON = {
    close: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" class="pchat__icon-close"><path d="M6 6l12 12M18 6 6 18"/></svg>',
    x: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>',
    reset: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12a8 8 0 1 0 2.4-5.7"/><path d="M4 4v4h4"/></svg>',
    send: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 3 10 14M21 3l-7 18-4-7-7-4z"/></svg>',
  };

  /* -------------------------------------------------------------------- DOM */
  const root = document.createElement('div');
  root.className = 'pchat';
  root.innerHTML = `
    <div class="pchat__tip" role="status" hidden>
      <span class="pchat__tip-text"></span>
      <button class="pchat__tip-close" type="button" aria-label="Dismiss">${ICON.x}</button>
    </div>
    <section class="pchat__panel" id="pchat-panel" role="dialog" aria-modal="false" aria-labelledby="pchat-name" data-lenis-prevent>
      <header class="pchat__head">
        <div class="pchat__avatar" aria-hidden="true">${robot()}</div>
        <div class="pchat__title">
          <p class="pchat__name" id="pchat-name"></p>
          <p class="pchat__status"><span class="pchat__status-dot"></span><span class="pchat__status-text">Connecting…</span></p>
        </div>
        <button class="pchat__head-btn" type="button" data-act="reset" aria-label="Start a new conversation" title="New conversation">${ICON.reset}</button>
        <button class="pchat__head-btn" type="button" data-act="close" aria-label="Close chat" title="Close">${ICON.x}</button>
      </header>
      <div class="pchat__body" role="log" aria-live="polite" aria-relevant="additions"></div>
      <footer class="pchat__foot">
        <form class="pchat__form" novalidate>
          <label class="sr-only" for="pchat-input" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Message</label>
          <textarea class="pchat__input" id="pchat-input" rows="1" maxlength="1500" placeholder="Ask about skills, projects or your idea…"></textarea>
          <button class="pchat__send" type="submit" aria-label="Send message" disabled>${ICON.send}</button>
        </form>
        <p class="pchat__privacy">Chats are stored to help answer your questions. Please don't share sensitive information. <button type="button" data-act="reset">Delete this chat</button></p>
      </footer>
    </section>
    <button class="pchat__launcher" type="button" aria-controls="pchat-panel" aria-expanded="false" aria-label="Open the portfolio AI assistant">
      ${robot('pchat__icon-chat')}${ICON.close}<span class="pchat__badge" hidden></span>
    </button>`;

  const $ = s => root.querySelector(s);
  const panel = $('.pchat__panel');
  const body = $('.pchat__body');
  const input = $('.pchat__input');
  const sendBtn = $('.pchat__send');
  const launcher = $('.pchat__launcher');
  const tip = $('.pchat__tip');
  $('.pchat__name').textContent = CFG.assistantName;
  $('.pchat__tip-text').textContent = CFG.tooltip;

  /* ---------------------------------------------------------------- helpers */
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  /** Small, safe Markdown subset: **bold**, *italic*, `code`, [links](https://…), lists, paragraphs. */
  function md(text) {
    const inline = s => esc(s)
      .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
      .replace(/(^|[^*])\*(?!\s)(.+?)\*(?!\*)/g, '$1<em>$2</em>')
      .replace(/`([^`]+)`/g, '<code>$1</code>')
      .replace(/\[([^\]]+)\]\(((?:https?:\/\/|mailto:|#)[^\s)]+)\)/g, (_, t, u) => `<a href="${u}"${u.startsWith('#') ? '' : ' target="_blank" rel="noopener noreferrer"'}>${t}</a>`)
      .replace(/(^|[\s(])((?:https?:\/\/)[^\s<)]+)/g, '$1<a href="$2" target="_blank" rel="noopener noreferrer">$2</a>')
      .replace(/(^|[\s(])([\w.+-]+@[\w-]+\.[\w.]+)/g, '$1<a href="mailto:$2">$2</a>');
    const blocks = String(text || '').trim().split(/\n{2,}/);
    return blocks.map(block => {
      const lines = block.split('\n');
      if (lines.every(l => /^\s*(?:[-*•]|\d+[.)])\s+/.test(l))) {
        const ordered = /^\s*\d/.test(lines[0]);
        const items = lines.map(l => `<li>${inline(l.replace(/^\s*(?:[-*•]|\d+[.)])\s+/, ''))}</li>`).join('');
        return ordered ? `<ol>${items}</ol>` : `<ul>${items}</ul>`;
      }
      return `<p>${lines.map(inline).join('<br>')}</p>`;
    }).join('');
  }

  function persist() {
    if (!store) return;
    try {
      store.setItem(KEY_LOG, JSON.stringify(log.slice(-80)));
      session ? store.setItem(KEY_SESSION, session) : store.removeItem(KEY_SESSION);
    } catch (_) { /* storage full: ignore */ }
  }

  function scrollDown() {
    requestAnimationFrame(() => { body.scrollTop = body.scrollHeight; });
  }

  async function fetchJSON(url, options = {}, timeout = 60000) {
    const ctrl = new AbortController();
    const t = setTimeout(() => ctrl.abort(), timeout);
    try {
      const res = await fetch(url, Object.assign({ headers: { Accept: 'application/json' }, signal: ctrl.signal }, options));
      let data = null;
      try { data = await res.json(); } catch (_) { data = null; }
      return { ok: res.ok, status: res.status, data };
    } finally {
      clearTimeout(t);
    }
  }
  const post = (payload, timeout) => fetchJSON(API + 'portfolio-chat.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify(payload),
  }, timeout);

  /* -------------------------------------------------------------- rendering */
  function renderItem(item) {
    let el;
    if (item.type === 'msg') {
      el = document.createElement('div');
      el.className = `pchat__msg pchat__msg--${item.role === 'user' ? 'user' : 'bot'}${item.error ? ' pchat__msg--error' : ''}`;
      el.innerHTML = (item.role === 'user' ? '' : `<span class="pchat__mini-avatar" aria-hidden="true">${robot()}</span>`)
        + `<div class="pchat__bubble">${item.role === 'user' ? `<p>${esc(item.text).replace(/\n/g, '<br>')}</p>` : md(item.text)}</div>`;
    } else if (item.type === 'quick') {
      el = document.createElement('div');
      el.className = 'pchat__quick';
      item.options.forEach(opt => {
        const b = document.createElement('button');
        b.type = 'button'; b.className = 'pchat__chip';
        b.textContent = typeof opt === 'string' ? opt : opt.label;
        b.addEventListener('click', () => {
          if (opt.href) { close(); const t = document.querySelector(opt.href); if (t) t.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth' }); return; }
          el.remove(); log = log.filter(x => x !== item); persist();
          send(typeof opt === 'string' ? opt : (opt.send || opt.label));
        });
        el.appendChild(b);
      });
    } else if (item.type === 'estimate') {
      el = estimateCard(item.data);
    } else if (item.type === 'inquiry') {
      el = inquiryCard(item);
    }
    if (el) body.appendChild(el);
    return el;
  }

  function add(item) {
    log.push(item);
    persist();
    const el = renderItem(item);
    scrollDown();
    return el;
  }

  function clearQuick() {
    body.querySelectorAll('.pchat__quick').forEach(n => n.remove());
    log = log.filter(x => x.type !== 'quick');
  }

  function estimateCard(e) {
    const el = document.createElement('div');
    el.className = 'pchat__card';
    const maxDays = Math.max(...e.phases.map(p => p.days[1]), 1);
    el.innerHTML = `
      <div class="pchat__card-top">
        <div><div class="pchat__card-label">Estimate</div><p class="pchat__card-title">${esc(e.project)}</p></div>
        <span class="pchat__pill pchat__pill--${esc(e.complexity)}">${esc(e.complexity)}</span>
      </div>
      <div class="pchat__total">${esc(e.total_label)}<small>Estimated development time</small></div>
      ${e.phases.map(p => `
        <div class="pchat__phase"><span>${esc(p.label)}</span><b>${esc(p.days_label)}</b>
          <div class="pchat__bar"><i style="width:${Math.round((p.days[1] / maxDays) * 100)}%"></i></div></div>`).join('')}
      <div class="pchat__tags">${(e.suggested_technologies || []).map(t => `<span>${esc(t)}</span>`).join('')}</div>
      <p class="pchat__note">${esc(e.disclaimer)}</p>`;
    return el;
  }

  function inquiryCard(item) {
    const d = item.data;
    const el = document.createElement('div');
    el.className = 'pchat__card pchat__inquiry' + (item.done ? ' is-done' : '');
    const rows = [
      ['Name', d.name], ['Email', d.email], ['Phone', d.phone], ['Project', d.project_description],
      ['Features', d.features], ['Budget', d.budget], ['Timeline', d.timeline],
    ].filter(([, v]) => v);
    el.innerHTML = `
      <div class="pchat__card-top"><div><div class="pchat__card-label">Project inquiry</div>
        <p class="pchat__card-title">${item.done ? 'Sent ✓' : 'Please check your details'}</p></div></div>
      <dl>${rows.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('')}</dl>
      <div class="pchat__actions">
        <button type="button" class="pchat__btn" data-inq="edit">Edit</button>
        <button type="button" class="pchat__btn pchat__btn--primary" data-inq="confirm">Confirm &amp; send</button>
      </div>`;
    el.querySelector('[data-inq="edit"]').addEventListener('click', () => send("I'd like to change some details in the inquiry."));
    el.querySelector('[data-inq="confirm"]').addEventListener('click', async ev => {
      const btn = ev.currentTarget;
      btn.disabled = true; btn.textContent = 'Sending…';
      try {
        const r = await post({ action: 'confirm_inquiry', session }, 30000);
        if (r.ok && r.data && r.data.ok) {
          item.done = true; persist();
          el.classList.add('is-done');
          el.querySelector('.pchat__card-title').textContent = 'Sent ✓';
          add({ type: 'msg', role: 'bot', text: r.data.reply });
        } else {
          add({ type: 'msg', role: 'bot', error: true, text: (r.data && r.data.error) || "Sorry, the inquiry couldn't be sent. Nothing was submitted. Please try again, or use the contact form." });
          btn.disabled = false; btn.innerHTML = 'Confirm &amp; send';
        }
      } catch (_) {
        add({ type: 'msg', role: 'bot', error: true, text: "Sorry, I couldn't reach the server, so nothing was submitted. Please try again, or email engineerawaius@gmail.com." });
        btn.disabled = false; btn.innerHTML = 'Confirm &amp; send';
      }
    });
    return el;
  }

  function showTyping() {
    const el = document.createElement('div');
    el.className = 'pchat__msg pchat__msg--bot pchat__typing-row';
    el.innerHTML = `<span class="pchat__mini-avatar" aria-hidden="true">${robot()}</span><div class="pchat__bubble pchat__typing" aria-label="Assistant is typing"><i></i><i></i><i></i></div>`;
    body.appendChild(el);
    scrollDown();
    return el;
  }

  function welcome() {
    add({ type: 'msg', role: 'bot', text: CFG.welcome });
    add({ type: 'quick', options: CFG.quickQuestions });
  }

  /* --------------------------------------------------------------- sending */
  async function send(text) {
    text = String(text || '').trim();
    if (!text || busy) return;
    busy = true; updateSend();
    setMood('thinking');
    clearQuick();
    add({ type: 'msg', role: 'user', text });
    const typing = showTyping();
    const minDelay = new Promise(r => setTimeout(r, reduceMotion ? 0 : 450));

    try {
      if (online) {
        let r;
        try {
          r = await post({ action: 'message', session, message: text });
        } catch (_) {
          r = { ok: false, status: 0, data: null };
        }
        await minDelay;
        typing.remove();
        if (r.data && r.data.session) { session = r.data.session; persist(); }
        if (r.ok && r.data && r.data.ok) {
          add({ type: 'msg', role: 'bot', text: r.data.reply });
          if (r.data.estimate) add({ type: 'estimate', data: r.data.estimate });
          if (r.data.pending_inquiry) add({ type: 'inquiry', data: r.data.pending_inquiry, done: false });
        } else if (r.status === 503 || r.status === 0 || r.status === 404) {
          setOnline(false);
          await answerOffline(text);
        } else {
          add({ type: 'msg', role: 'bot', error: true, text: (r.data && r.data.error) || 'Sorry, something went wrong. Please try again.' });
        }
      } else {
        await minDelay;
        typing.remove();
        await answerOffline(text);
      }
    } finally {
      if (typing.isConnected) typing.remove();
      busy = false; updateSend();
      setMood('happy');
    }
  }

  let moodTimer = 0;
  function setMood(mood) {
    root.classList.remove('is-thinking', 'is-happy');
    clearTimeout(moodTimer);
    if (mood) root.classList.add('is-' + mood);
    if (mood === 'happy') moodTimer = setTimeout(() => root.classList.remove('is-happy'), 1800);
  }

  function updateSend() {
    sendBtn.disabled = busy || !input.value.trim();
  }

  async function reset() {
    const old = session;
    session = null;
    log = [];
    persist();
    body.innerHTML = '';
    if (old && online) {
      post({ action: 'reset', session: old }, 15000).catch(() => {});
    }
    welcome();
    input.focus();
  }

  /* ------------------------------------------------------------ open/close */
  function open(prefill) {
    hideTip();
    root.classList.add('is-open');
    launcher.setAttribute('aria-expanded', 'true');
    launcher.setAttribute('aria-label', 'Close the portfolio AI assistant');
    if (window.matchMedia('(max-width: 520px)').matches) document.documentElement.classList.add('pchat-lock');
    if (!body.childElementCount) log.length ? log.forEach(renderItem) : welcome();
    scrollDown();
    if (prefill) send(prefill);
    else setTimeout(() => input.focus({ preventScroll: true }), 250);
  }
  function close() {
    root.classList.remove('is-open');
    launcher.setAttribute('aria-expanded', 'false');
    launcher.setAttribute('aria-label', 'Open the portfolio AI assistant');
    document.documentElement.classList.remove('pchat-lock');
  }
  function hideTip() {
    tip.hidden = true;
    if (store) store.setItem(KEY_TIP, '1');
  }

  launcher.addEventListener('click', () => (root.classList.contains('is-open') ? close() : open()));
  root.addEventListener('click', e => {
    const act = e.target.closest('[data-act]');
    if (!act) return;
    if (act.dataset.act === 'close') { close(); launcher.focus(); }
    if (act.dataset.act === 'reset') reset();
  });
  $('.pchat__tip-close').addEventListener('click', hideTip);
  tip.addEventListener('click', e => { if (!e.target.closest('.pchat__tip-close')) open(); });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && root.classList.contains('is-open')) { close(); launcher.focus(); }
  });

  $('.pchat__form').addEventListener('submit', e => {
    e.preventDefault();
    if (busy || !input.value.trim()) return; // keep the text until the assistant is ready
    const text = input.value;
    input.value = '';
    autoGrow();
    send(text);
  });
  input.addEventListener('keydown', e => {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
      e.preventDefault();
      $('.pchat__form').requestSubmit();
    }
  });
  function autoGrow() {
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 120) + 'px';
    updateSend();
  }
  input.addEventListener('input', autoGrow);

  /* ------------------------------------------------------ online detection */
  function setOnline(value) {
    online = value;
    root.classList.toggle('is-online', value);
    $('.pchat__status-text').textContent = value ? 'Online' : 'Basic mode · AI offline';
    $('.pchat__badge').hidden = !value;
  }

  const ready = (async () => {
    try {
      const r = await fetchJSON(API + 'health.php', {}, 6000);
      setOnline(!!(r.ok && r.data && r.data.ai === true));
    } catch (_) {
      setOnline(false);
    }
    return online;
  })();

  /* ============================================================ OFFLINE MODE
     Answers from data/knowledge.json when the AI backend isn't available. */
  async function loadKnowledge() {
    if (knowledge) return knowledge;
    const r = await fetchJSON(CFG.knowledgeUrl, {}, 8000);
    knowledge = r.ok && r.data ? r.data : null;
    return knowledge;
  }

  const CATEGORY_WORDS = [
    ['ai_chatbot', /chat ?bot|ai assistant|virtual assistant|\bbot\b/],
    ['ecommerce', /e-?commerce|online (store|shop)|\bshop\b|\bstore\b|sell (products|online)|cart/],
    ['booking_system', /booking|reservation|appointment|scheduling/],
    ['restaurant_website', /restaurant|cafe|café|food|menu/],
    ['management_system', /management system|inventory|school|hospital|\bcrm\b|\berp\b|\bhr\b|admin panel|dashboard system/],
    ['portfolio_website', /portfolio|personal (site|website)|resume site/],
    ['automation_system', /automat|google sheets|workflow|webhook/],
    ['api_integration', /\bapi\b|integrat/],
    ['business_website', /business|company|corporate|agency|landing page|brand/],
    ['custom_php_app', /web ?app|application|custom php|\bportal\b|\bsystem\b|platform/],
  ];

  function detectCategory(t) {
    for (const [key, re] of CATEGORY_WORDS) if (re.test(t)) return key;
    if (/website|site|web page/.test(t)) return 'business_website';
    return null;
  }

  function estimateLocal(kb, input) {
    const rules = kb.estimation;
    const cat = rules.categories[input.category];
    let [min, max] = cat.weeks[input.complexity];
    const included = cat.included || [];
    ['admin_dashboard', 'ai_features', 'payment_integration', 'multilingual'].forEach(f => {
      if (input[f] && !included.includes(f) && rules.extras[f]) { min += rules.extras[f].weeks[0]; max += rules.extras[f].weeks[1]; }
    });
    const half = v => Math.round(v * 2) / 2;
    min = half(min); max = Math.max(min, half(max));
    const hasInt = input.ai_features || input.payment_integration || included.includes('ai_features');
    const phases = rules.phases.filter(p => !p.only_if_integrations || hasInt);
    const share = phases.reduce((s, p) => s + p.share, 0) || 1;
    const dpw = rules.working_days_per_week || 5;
    const fmt = w => String(Math.round(w * 10) / 10);
    const label = (max <= 1 && min < 1) ? `about ${Math.round(min * 5)} to ${Math.round(max * 5)} working days`
      : min === max ? `about ${fmt(min)} week${min === 1 ? '' : 's'}` : `${fmt(min)} to ${fmt(max)} weeks`;
    return {
      project: cat.label, category: input.category, complexity: input.complexity,
      total_weeks: [min, max], total_label: label,
      phases: phases.map(p => {
        const lo = Math.max(1, Math.round(min * dpw * p.share / share));
        const hi = Math.max(lo, Math.ceil(max * dpw * p.share / share));
        return { label: p.label, days: [lo, hi], days_label: lo === hi ? (lo === 1 ? '1 day' : `${lo} days`) : `${lo} to ${hi} days` };
      }),
      suggested_technologies: cat.tech, typical_features: cat.typical_features,
      suggested_extras: cat.suggested_extras || [], disclaimer: rules.disclaimer,
    };
  }

  async function answerOffline(text) {
    const kb = await loadKnowledge().catch(() => null);
    const contactChips = [{ label: 'Open the contact form', href: '#contact' }];
    if (!kb) {
      add({ type: 'msg', role: 'bot', text: "I'm offline at the moment. You can reach Awais at engineerawaius@gmail.com or through the contact form." });
      add({ type: 'quick', options: contactChips });
      return;
    }
    const t = text.toLowerCase();
    const p = kb.profile, c = kb.contact;
    const reply = (msg, quick) => { add({ type: 'msg', role: 'bot', text: msg }); if (quick) add({ type: 'quick', options: quick }); };
    const restaurant = kb.projects.find(x => x.id === 'ai-restaurant-assistant');
    const basicNote = "\n\n*I'm in basic mode right now, so for detailed questions it's best to contact Awais directly.*";

    // Prices are never quoted
    if (/price|cost|budget|rate|charge|how much|fee/.test(t) && !/how long|time/.test(t)) {
      return reply(kb.pricing_policy.replace(' The assistant must never quote prices.', ''), contactChips);
    }
    // Time estimates
    if (/how long|timeline|time frame|timeframe|duration|estimate|how many (weeks|days)|deadline|take to (build|develop|make)/.test(t)) {
      const category = detectCategory(t);
      if (!category) {
        return reply('Happy to give a rough estimate! What kind of project is it?', [
          'A business website', 'An e-commerce store', 'A restaurant website', 'An AI chatbot', 'A booking system', 'A management system',
        ].map(l => ({ label: l, send: `How long would ${l.toLowerCase()} take?` })));
      }
      const complexity = /simple|basic|small|static|landing|few pages/.test(t) ? 'simple'
        : /complex|advanced|large|full|enterprise|big|complete/.test(t) ? 'complex' : 'medium';
      const est = estimateLocal(kb, {
        category, complexity,
        admin_dashboard: /admin|dashboard/.test(t), ai_features: /\bai\b|chatbot/.test(t) && category !== 'ai_chatbot',
        payment_integration: /payment|stripe|jazzcash|easypaisa|checkout/.test(t), multilingual: /multi-?lingual|languages|urdu/.test(t),
      });
      reply(`Here's a rough estimate for a **${complexity}** ${est.project.toLowerCase()}: **${est.total_label}**. Simple projects take less time and complex ones more, depending on features, design and integrations. A final estimate needs a review of your full requirements.`);
      add({ type: 'estimate', data: est });
      return add({ type: 'quick', options: [`What features does a ${est.project.toLowerCase()} usually need?`, ...contactChips] });
    }
    // Restaurant assistant details
    if (restaurant && /restaurant (assistant|ai|chatbot)|saffron|ember|ai restaurant|reservation|booking system work|google sheets|sheets automation|menu (question|information|info)/.test(t)) {
      if (/sheet|automat|email notif/.test(t)) return reply(restaurant.how_google_sheets_automation_works);
      if (/reserv|book/.test(t)) return reply(restaurant.how_reservations_work);
      if (/menu/.test(t)) return reply(restaurant.how_menu_answers_work);
      if (/problem|why/.test(t)) return reply(restaurant.problem_solved);
      if (/tech|stack|built with|language/.test(t)) return reply(`It's built with ${restaurant.technologies.join(', ')}.`);
      return reply(`**${restaurant.name}**: ${restaurant.summary}\n\n${restaurant.key_features.map(f => `- ${f}`).join('\n')}`,
        ['How does the reservation system work?', 'How does Google Sheets automation work?', 'Which technologies were used?']);
    }
    // Wants to build something: consultation
    if (/want to (build|create|make|develop)|need (a|an) |looking for (a|an)|build me|make me|can you (build|create|make)|i have (a|an) (idea|project)/.test(t)) {
      const category = detectCategory(t);
      if (category) {
        const cat = kb.estimation.categories[category];
        return reply(`Great idea! A **${cat.label.toLowerCase()}** usually includes:\n${cat.typical_features.map(f => `- ${f}`).join('\n')}\n\nUseful extras: ${cat.suggested_extras.join(', ')}. Is it a simple project or a more complete one with an admin dashboard and integrations?`,
          [`How long would a simple ${cat.label.toLowerCase()} take?`, `How long would a complete ${cat.label.toLowerCase()} with an admin dashboard take?`, ...contactChips]);
      }
      return reply('Sounds exciting! What would you like to build: a business website, an online store, a restaurant site, an AI chatbot, a booking system or something custom?',
        ['A business website', 'An e-commerce store', 'An AI chatbot', 'A booking system'].map(l => ({ label: l, send: `I want to build ${l.toLowerCase()}.` })));
    }
    // Contact
    if (/contact|reach|email|e-mail|linkedin|hire|get in touch|talk to|call|phone|whatsapp/.test(t)) {
      return reply(`You can reach Awais at **${c.email}**, on [LinkedIn](${c.linkedin}) or [GitHub](${c.github}), or through the contact form at the bottom of this page. ${p.availability}`, contactChips);
    }
    // Services
    if (/service|offer|what can you do|what do you do|help (me )?with/.test(t)) {
      return reply(`Here's what Awais offers:\n${kb.services.map(s => `- **${s.name}**: ${s.description}`).join('\n')}`, ['I want to build a website.', 'How long will my project take?']);
    }
    // Projects
    if (/project|portfolio|work|built|made|case stud|example/.test(t)) {
      return reply(`Here are Awais's featured projects:\n${kb.projects.map(x => `- **${x.name}**: ${x.summary}`).join('\n')}`,
        ['What is the AI Restaurant Assistant?', 'How does the reservation system work?']);
    }
    // "Can you …?" capability questions matched against the skills list
    const skillHits = [];
    kb.skills.forEach(group => group.items.forEach(item => {
      const words = item.toLowerCase().replace(/\(.*?\)/g, '').split(/[\s/&,]+/).filter(w => w.length > 2 && !['and', 'the', 'web', 'development'].includes(w));
      if (words.some(w => new RegExp(`\\b${w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}`).test(t))) skillHits.push({ item, group: group.category });
    }));
    if (skillHits.length && /can you|do you|are you|know|work with|experience|use|build|integrat|automat|develop/.test(t)) {
      const uniq = [...new Map(skillHits.map(h => [h.item, h])).values()].slice(0, 4);
      return reply(`Yes. ${uniq.map(h => `**${h.item}** (${h.group})`).join(', ')} ${uniq.length > 1 ? 'are' : 'is'} part of Awais's skill set. ${/chatbot|\bai\b/.test(t) && restaurant ? `For example, he built the ${restaurant.name}.` : ''}`, ['Show me your projects.', 'I want to build a website.']);
    }
    // Skills
    if (/skill|technolog|stack|tools?\b|language|framework|strong|good at|expert/.test(t)) {
      return reply(kb.skills.map(s => `- **${s.category}**: ${s.items.slice(0, 6).join(', ')}`).join('\n'), ['Show me your projects.', 'What services do you offer?']);
    }
    // About
    if (/who|about|yourself|awais|experience|background|education|study|job|work at|location|where/.test(t)) {
      return reply(`${p.summary}\n\n- **Current role:** ${p.current_position}\n- **Education:** ${p.education}\n- **Location:** ${p.location}`, ['What skills do you have?', 'Show me your projects.']);
    }
    // Greetings
    if (/^(hi|hello|hey|salam|assalam|aoa|good (morning|evening|afternoon))\b/.test(t)) {
      return reply('Hello! 👋 How can I help you today?', CFG.quickQuestions.slice(0, 4));
    }
    // FAQ
    const faq = kb.faq.find(f => f.q.toLowerCase().split(/\W+/).filter(w => w.length > 4).filter(w => t.includes(w)).length >= 2);
    if (faq) return reply(faq.a);

    reply(`I'm not sure about that one.${basicNote}`, [...CFG.quickQuestions.slice(0, 3), ...contactChips]);
  }

  /* ------------------------------------------------------------------ boot */
  try { log = store ? JSON.parse(store.getItem(KEY_LOG) || '[]') : []; } catch (_) { log = []; }
  if (!Array.isArray(log)) log = [];

  const mount = () => {
    document.body.appendChild(root);
    if (store && !store.getItem(KEY_TIP) && !log.length) {
      setTimeout(() => { if (!root.classList.contains('is-open')) tip.hidden = false; }, CFG.tooltipDelay);
    }
  };
  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', mount) : mount();

  window.PortfolioChat = { open, close, send: t => { open(); send(t); }, reset };
  window.PortfolioAPI = { base: API, ready };
})();
