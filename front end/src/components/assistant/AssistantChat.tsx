import { useEffect, useRef, useState, type FormEvent, type KeyboardEvent } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { createPortal } from 'react-dom';
import { ArrowUp, Bot, CarFront, CircleAlert, GitCompareArrows, Languages, Leaf, Minus, RotateCcw, Wallet, X } from 'lucide-react';
import { ChatError, messageLength, messageLimit, phpChat, validMessage, type ChatClient, type Reply } from './api';
import VehicleCard from './VehicleCard';
import './chat.css';

const mockMode = import.meta.env.DEV && import.meta.env.VITE_ASSISTANT_MOCK === '1';
const compactQuery = '(max-width: 560px), (max-height: 450px) and (pointer: coarse)';
type Turn = { id: number; message: string; reply?: Reply };
const suggestions = [
  { label: 'Browse vehicles', question: 'Show available vehicles', Icon: CarFront },
  { label: 'Search by budget', question: 'Find cars under 100 lakhs', Icon: Wallet },
  { label: 'Compare cars', question: 'Compare two vehicles', Icon: GitCompareArrows },
  { label: 'Explore hybrids', question: 'Show hybrid vehicles', Icon: Leaf },
];
const extraSuggestions = [
  'දැනට තියෙන වාහන මොනවාද?', 'Automatic car ekak thiyenawada?',
];

function VehicleRecommendations({ reply, onView }: { reply: Reply; onView: () => void }) {
  const [visible, setVisible] = useState(3);
  const cards = useRef<HTMLDivElement>(null);
  const revealFrom = useRef<number>();
  const total = reply.vehicles.length;
  const count = total > 4 ? Math.min(visible, total) : total;
  const more = Math.min(3, total - count);
  useEffect(() => {
    if (revealFrom.current === undefined) return;
    cards.current?.querySelectorAll<HTMLAnchorElement>('article a')[revealFrom.current]?.focus();
    revealFrom.current = undefined;
  }, [count]);
  if (!total) return null;
  return (
    <div className="chat-car-list" ref={cards}>
      {reply.vehicles.slice(0, count).map(car => <VehicleCard key={car.id} car={car} onView={onView}
        reasons={reply.recommendations?.find(recommendation => recommendation.id === car.id)?.reasons} />)}
      {total > 4 && (
        <div className="chat-car-pagination">
          <span role="status">{count} of {total} vehicles shown</span>
          <button type="button" className="chat-suggestion" aria-disabled={more === 0}
            onClick={() => {
              if (!more) return;
              revealFrom.current = count;
              setVisible(count + more);
            }}>
            {more ? `Show ${more} more` : 'All vehicles shown'}
          </button>
        </div>
      )}
    </div>
  );
}

export default function AssistantChat() {
  const { pathname } = useLocation();
  const isPublic = pathname === '/' || pathname === '/tax-calculation';
  const [open, setOpen] = useState(false);
  const [closing, setClosing] = useState(false);
  const [compact, setCompact] = useState(() => window.matchMedia(compactQuery).matches);
  const [turns, setTurns] = useState<Turn[]>([]);
  const [draft, setDraft] = useState('');
  const [pending, setPending] = useState<'send' | 'reset' | null>(null);
  const [error, setError] = useState<ChatError | null>(null);
  const [notice, setNotice] = useState('');
  const [retryText, setRetryText] = useState('');
  const [until, setUntil] = useState(0);
  const [now, setNow] = useState(Date.now);
  const launcher = useRef<HTMLButtonElement>(null);
  const input = useRef<HTMLTextAreaElement>(null);
  const panel = useRef<HTMLElement>(null);
  const list = useRef<HTMLDivElement>(null);
  const inFlight = useRef<AbortController | null>(null);
  const closeTimer = useRef<number>();
  const client = useRef<Promise<ChatClient>>();
  const composing = useRef(false);
  const nextId = useRef(0);
  const wait = Math.max(0, Math.ceil((until - now) / 1000));
  const draftLength = messageLength(draft);

  const getClient = () => {
    if (!client.current) {
      client.current = import.meta.env.DEV && import.meta.env.VITE_ASSISTANT_MOCK === '1'
        ? import('./mock').then(module => module.createMockChat()) : Promise.resolve(phpChat);
    }
    return client.current;
  };

  useEffect(() => () => {
    inFlight.current?.abort();
    window.clearTimeout(closeTimer.current);
  }, []);
  useEffect(() => {
    const query = window.matchMedia(compactQuery);
    const update = () => setCompact(query.matches);
    query.addEventListener('change', update);
    return () => query.removeEventListener('change', update);
  }, []);
  useEffect(() => {
    if (!open || !isPublic) return;
    if (panel.current) panel.current.inert = false;
    (compact ? panel.current : input.current)?.focus({ preventScroll: true });
    const viewport = window.visualViewport;
    if (!compact || !viewport) return;
    const update = () => {
      panel.current?.style.setProperty('--chat-viewport-height', `${viewport.height}px`);
      panel.current?.style.setProperty('--chat-viewport-top', `${viewport.offsetTop}px`);
    };
    update();
    viewport.addEventListener('resize', update);
    viewport.addEventListener('scroll', update);
    return () => {
      viewport.removeEventListener('resize', update);
      viewport.removeEventListener('scroll', update);
    };
  }, [open, isPublic, compact]);
  useEffect(() => {
    if (open && list.current) list.current.scrollTop = list.current.scrollHeight;
  }, [open, turns, pending, error]);
  useEffect(() => {
    const field = input.current;
    if (!open || !isPublic || !field) return;
    field.style.height = 'auto';
    field.style.height = Math.min(112, field.scrollHeight) + 'px';
  }, [draft, open, isPublic, compact]);
  useEffect(() => {
    if (until <= Date.now()) return;
    const timer = window.setInterval(() => {
      const time = Date.now();
      setNow(time);
      if (time >= until) window.clearInterval(timer);
    }, 250);
    return () => window.clearInterval(timer);
  }, [until]);

  const close = () => {
    if (panel.current) panel.current.inert = true;
    setOpen(false);
    launcher.current?.focus({ preventScroll: true });
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      setClosing(true);
      window.clearTimeout(closeTimer.current);
      closeTimer.current = window.setTimeout(() => setClosing(false), 140);
    }
  };

  async function perform(kind: 'send' | 'reset', message = '', retry = false) {
    if (inFlight.current || Date.now() < until || (kind === 'send' && !validMessage(message))) return;
    const controller = new AbortController();
    inFlight.current = controller;
    const timer = window.setTimeout(() => controller.abort('timeout'), 35000);
    setPending(kind);
    setError(null);
    setNotice('');
    setRetryText('');
    const id = ++nextId.current;
    if (kind === 'send') {
      setDraft('');
      if (!retry) setTurns(previous => [...previous, { id, message }]);
    }
    try {
      const adapter = await getClient();
      if (kind === 'reset') {
        await adapter.reset(controller.signal);
        if (controller.signal.aborted) return;
        setTurns([]);
        setDraft('');
        setNotice('New conversation started.');
      } else {
        const { reply, expired } = await adapter.send(message, controller.signal);
        if (controller.signal.aborted) return;
        if (expired) {
          setNotice('Your previous session expired. A new conversation has started.');
          setTurns([{ id, message, reply }]);
        } else {
          setTurns(previous => retry
            ? previous.map((turn, index) => index === previous.length - 1 ? { ...turn, reply } : turn)
            : previous.map(turn => turn.id === id ? { ...turn, reply } : turn));
        }
      }
    } catch (cause) {
      if (controller.signal.aborted && controller.signal.reason !== 'timeout') return;
      const failure = cause instanceof ChatError ? cause : new ChatError(controller.signal.reason === 'timeout'
        ? 'The request took too long. Please try again when ready.' : 'The assistant is temporarily unavailable.');
      setError(failure);
      if (failure.retryAfter) {
        const time = Date.now();
        setNow(time);
        setUntil(time + failure.retryAfter * 1000);
      }
      if (kind === 'send' && failure.retryable) setRetryText(message);
    } finally {
      window.clearTimeout(timer);
      if (inFlight.current === controller) {
        inFlight.current = null;
        setPending(null);
      }
    }
  }

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (!composing.current) void perform('send', draft);
  };
  const keyboard = (event: KeyboardEvent<HTMLTextAreaElement>) => {
    if (event.key === 'Enter' && !event.shiftKey && !composing.current && !event.nativeEvent.isComposing && event.keyCode !== 229) {
      event.preventDefault();
      void perform('send', draft);
    }
  };
  if (!isPublic) return null;

  const latest = turns[turns.length - 1]?.reply;
  const compareRecommendations = {
    en: ['Compare first two', 'Compare the first two'],
    si: ['මුල් වාහන දෙක සසඳන්න', 'මුල් වාහන දෙක සසඳන්න'],
    singlish: ['Palaweni dekama compare karanna', 'Compare palaweni dekama'],
    mixed: ['මුල් දෙක compare කරන්න', 'මුල් දෙක compare කරන්න'],
  }[latest?.language ?? 'en'];
  const engineQuestion = {
    en: ['Engine capacity', 'What is its engine capacity?'],
    si: ['එන්ජින් ධාරිතාව', 'ඒ වාහනයේ එන්ජින් ධාරිතාව කීයද?'],
    singlish: ['Engine capacity eka', 'Engine capacity eka keeyada?'],
    mixed: ['Engine capacity එක', 'Engine capacity එක කීයද?'],
  }[latest?.language ?? 'en'];
  const followUps = latest && !latest.clarificationRequired && latest.showVehicleCards !== false && latest.vehicles.length > 0
    ? latest.vehicles.length > 1
      ? [compareRecommendations]
      : latest.vehicles[0]?.engine_cc != null ? [engineQuestion] : []
    : [];
  return createPortal(
    <div className="automart-chat">
      {(open || closing) && (
        <section id="automart-chat-panel" ref={panel} className={`automart-chat-panel${open ? '' : ' chat-closing'}`} tabIndex={-1}
          role="dialog" aria-labelledby="automart-chat-title" aria-hidden={!open || undefined} aria-modal={open && compact || undefined}
          onKeyDown={event => {
            if (event.key === 'Escape' && !event.nativeEvent.isComposing) { event.stopPropagation(); close(); }
            if (event.key === 'Tab' && compact) {
              const items = [...event.currentTarget.querySelectorAll<HTMLElement>('button:not(:disabled), textarea, a[href], summary')]
                .filter(item => item.getClientRects().length > 0);
              const first = items[0];
              const last = items[items.length - 1];
              const active = document.activeElement;
              if (event.shiftKey && (active === first || active === event.currentTarget)) {
                event.preventDefault();
                last?.focus();
              } else if (!event.shiftKey && active === last) {
                event.preventDefault();
                first?.focus();
              }
            }
          }}>
          <header className="chat-header">
            <span className="chat-mark"><Bot size={19} aria-hidden="true" /></span>
            <div className="min-w-0 flex-1">
              <h2 id="automart-chat-title">D&amp;N Assistant</h2>
              <p>Your AI vehicle advisor</p>
            </div>
            <button className="chat-icon" aria-label="New conversation" title="New conversation" disabled={!!pending || wait > 0}
              onClick={() => void perform('reset')}><RotateCcw size={17} /></button>
            <button className="chat-icon" aria-label="Minimize chat" title="Minimize chat" onClick={close}><Minus size={17} /></button>
            <button className="chat-icon" aria-label="Close chat" title="Close chat" onClick={close}><X size={17} /></button>
          </header>
          {mockMode && <p className="chat-preview"><span aria-hidden="true" />Mock preview · Synthetic inventory</p>}
          <div className="chat-scroll" ref={list}>
            {turns.length === 0 && (
              <div className="chat-welcome">
                <h3>Find your next car.</h3>
                <p>Tell me what you’re looking for. I’ll help you explore available vehicles and find the right match for your budget.</p>
                <div className="chat-tiles">
                  {suggestions.map(({ label, question, Icon }) => <button type="button" key={label}
                    onClick={() => { setDraft(question); input.current?.focus(); }}>
                    <Icon size={17} aria-hidden="true" />{label}</button>)}
                </div>
                <details className="chat-more">
                  <summary>More examples</summary>
                  <div className="chat-followups">
                    {extraSuggestions.map(question => <button type="button" className="chat-suggestion" key={question}
                      onClick={() => { setDraft(question); input.current?.focus(); }}>{question}</button>)}
                  </div>
                </details>
                <p className="chat-languages"><Languages size={14} aria-hidden="true" /> English · <span lang="si">සිංහල</span> · Singlish</p>
              </div>
            )}
            <div role="log" aria-label="Conversation" aria-live="polite" aria-relevant="additions text">
              {turns.map(turn => (
                <div key={turn.id} className="chat-turn">
                  <p className="chat-message chat-user"><span className="sr-only">You: </span>{turn.message}</p>
                  {turn.reply && (
                    <div className="chat-turn-reply" lang={turn.reply.language === 'si' ? 'si' : turn.reply.language === 'singlish' ? 'si-Latn' : undefined}>
                      <p className="chat-message chat-reply">
                        <span className="sr-only">Assistant: </span>{turn.reply.message}
                      </p>
                      {turn.reply.handover && <Link to="/#contact" onClick={close} className="chat-car-link"
                        state={turn.reply.inquiryVehicleId ? { inquiryVehicleId: turn.reply.inquiryVehicleId } : undefined}>
                        {{ en: 'Contact the dealership', si: 'අලෙවි ආයතනය අමතන්න',
                          singlish: 'Dealership ekata contact karanna', mixed: 'Dealership එක අමතන්න' }[turn.reply.language]}
                      </Link>}
                      {turn.reply.showVehicleCards !== false && <VehicleRecommendations reply={turn.reply} onView={close} />}
                    </div>
                  )}
                </div>
              ))}
            </div>
            {followUps.length > 0 && !pending && !error && <div className="chat-followups">
              {followUps.map(([label, question]) => <button type="button" className="chat-suggestion" key={question}
                onClick={() => { setDraft(question); input.current?.focus(); }}>{label}</button>)}
            </div>}
            {notice && <p role="status" className="chat-notice">{notice}</p>}
            {pending && <p role="status" className="chat-typing">
              <span className="chat-pulse" aria-hidden="true"><i /><i /><i /></span>
              {pending === 'send' ? 'Preparing a reply…' : 'Starting a new conversation…'}
            </p>}
            {error && <div className="chat-error">
              <CircleAlert size={18} aria-hidden="true" />
              <div><p role="alert">{error.message}</p>
              {error.requestId && <p className="mt-1 break-all text-xs">Request ID {error.requestId}</p>}
              {retryText && <button className="mt-1 min-h-9 font-semibold underline disabled:no-underline" disabled={wait > 0 || !!pending}
                onClick={() => void perform('send', retryText, true)}>Retry</button>}
              {wait > 0 && <span className="ml-2 tabular-nums">{wait}s</span>}
              </div>
            </div>}
          </div>
          <form className="chat-composer" onSubmit={submit}>
            <label htmlFor="automart-chat-input" className="sr-only">Message</label>
            <p id="automart-chat-shortcuts" className="sr-only">Enter sends. Shift plus Enter starts a new line.</p>
            <div className="chat-compose-field">
              <textarea id="automart-chat-input" ref={input} value={draft} rows={1}
                placeholder="Ask about your next car..."
                aria-describedby={draftLength >= 850 ? 'automart-chat-shortcuts automart-chat-count' : 'automart-chat-shortcuts'}
                onChange={e => setDraft(e.target.value)} onKeyDown={keyboard}
                onCompositionStart={() => { composing.current = true; }} onCompositionEnd={() => { composing.current = false; }} />
              <button className="chat-send" type="submit" aria-label="Send message" title="Send message (Enter)" disabled={!validMessage(draft) || !!pending || wait > 0}><ArrowUp size={19} /></button>
            </div>
            {draftLength >= 850 && <p id="automart-chat-count" className={`chat-count ${draftLength > messageLimit ? 'chat-over-limit' : ''}`}>{draftLength}/{messageLimit}</p>}
          </form>
        </section>
      )}
      <button ref={launcher} type="button" className="automart-chat-launcher" aria-label={open ? 'Hide vehicle assistant' : 'Open vehicle assistant'}
        aria-expanded={open} aria-controls={open ? 'automart-chat-panel' : undefined} onClick={() => open ? close() : setOpen(true)}>
        {open ? <Minus size={20} aria-hidden="true" /> : <Bot size={21} aria-hidden="true" />}
        <span>{open ? 'Minimize' : 'Ask AI'}</span>
      </button>
    </div>, document.body
  );
}
