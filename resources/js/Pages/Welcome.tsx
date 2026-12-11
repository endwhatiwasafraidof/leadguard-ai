import { useEffect, useRef, useState, type KeyboardEvent } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowRight, ArrowUpRight, BellRing, BookOpen, Check, ChevronRight, Copy, Cpu, Database, Fingerprint, GitBranch, Layers3, Loader2, Radio, RotateCcw, Send, Sparkles, Terminal, Zap } from 'lucide-react';
import { ApplicationLogo } from '@/Components/ApplicationLogo';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';

type Scenario = {
    title: string; name: string; username: string; initial: string;
    message: string; reply: string; score: number; temperature: 'Hot' | 'Warm' | 'Spam';
    tags: string[]; color: string; bar: string;
};

const scenarios: Scenario[] = [
    { title: '🔥 Горячий лид (92)', name: 'Дмитрий Соколов', username: '@dmitry_stroy', initial: 'Д',
        message: 'Нужен лендинг для строительной компании. Бюджет 90 000 ₽, запуск через 3 недели. Мой номер +7 913 555-34-12.',
        reply: 'Лендинг под ключ — от 65 000 ₽, срок от 10 рабочих дней. Зафиксировал задачу и контакт. Передаю заявку менеджеру!',
        score: 92, temperature: 'Hot', tags: ['+7 913 555-34-12', '90 000 ₽', '3 недели'], color: 'border-orange-500/30 bg-orange-500/10 text-orange-300', bar: 'text-orange-400' },
    { title: '🌤 Тёплый запрос (54)', name: 'Елена Морозова', username: '@elena_marketing', initial: 'Е',
        message: 'Здравствуйте! Делаете Telegram-ботов для записи на консультации? Ориентируемся на 60 000 ₽, пока сравниваем варианты.',
        reply: 'Да, разрабатываем ботов от 45 000 ₽. Подскажите, когда планируете запуск и нужна ли интеграция с вашей CRM?',
        score: 54, temperature: 'Warm', tags: ['Бюджет: 60 000 ₽', 'Контакт уточняется', 'Срок не указан'], color: 'border-amber-400/30 bg-amber-400/10 text-amber-200', bar: 'text-amber-300' },
    { title: '🚫 Спам (8)', name: 'Рекламная рассылка', username: '@promo_channel', initial: 'Р',
        message: 'Раскрутка каналов! Быстрый заработок без вложений, тысячи подписчиков за один день. Пишите в личку!',
        reply: 'Здесь принимаются обращения по разработке сайтов и ботов. Спасибо за понимание.',
        score: 8, temperature: 'Spam', tags: ['Массовая рассылка', 'Нецелевой запрос', 'Без уведомления'], color: 'border-zinc-600 bg-zinc-800 text-zinc-300', bar: 'text-zinc-500' },
];

const steps = [
    { icon: Send, name: 'Telegram Webhook', label: 'Принимаем обращение', detail: 'Секрет интеграции определяет компанию. Контроллер принимает обновление и сразу ставит задачу в очередь.', code: 'POST /api/webhooks/telegram/…' },
    { icon: Layers3, name: 'Redis Queue', label: 'Обрабатываем в фоне', detail: 'Воркер забирает задачу, проверяет квоту. Повтор сообщения использует сохранённый результат анализа.', code: 'ProcessTelegramUpdateJob' },
    { icon: Cpu, name: 'AI Scoring & Knowledge', label: 'Собираем контекст', detail: 'Активная база знаний и последние 15 сообщений поступают в анализатор. На выходе — контакты, бюджет и скоринг.', code: 'LeadAnalyzerInterface' },
    { icon: BellRing, name: 'Instant Owner Alert', label: 'Передаём главное', detail: 'Владелец получает карточку лида: задача, контакты, бюджет и резюме. После доставки статус меняется на handoff.', code: 'status → handoff' },
];

const primaryButton = 'h-12 gap-2 rounded-xl !bg-orange-500 px-5 text-sm font-semibold !text-zinc-950 shadow-[0_0_28px_-10px_#f97316] transition-all hover:!bg-orange-400 hover:shadow-[0_0_38px_-8px_#f97316] focus-visible:ring-orange-300';

function ScenarioPlayback({ scenario }: { scenario: Scenario }) {
    const [phase, setPhase] = useState(0);
    const [score, setScore] = useState(0);
    useEffect(() => {
        const preference = window.matchMedia('(prefers-reduced-motion: reduce)');
        const timers: number[] = [];
        if (preference.matches) setPhase(3);
        else {
            timers.push(window.setTimeout(() => setPhase(1), 250));
            timers.push(window.setTimeout(() => setPhase(2), 850));
            timers.push(window.setTimeout(() => setPhase(3), 1350));
        }
        const reduceMotion = () => { if (preference.matches) { timers.forEach(window.clearTimeout); setPhase(3); } };
        preference.addEventListener('change', reduceMotion);
        return () => { timers.forEach(window.clearTimeout); preference.removeEventListener('change', reduceMotion); };
    }, []);

    useEffect(() => {
        if (phase < 3) return;
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) { setScore(scenario.score); return; }
        let frame = 0;
        const start = performance.now();
        const tick = (now: number) => {
            const progress = Math.min(1, (now - start) / 850);
            setScore(Math.round(scenario.score * (1 - Math.pow(1 - progress, 3))));
            if (progress < 1) frame = requestAnimationFrame(tick);
        };
        frame = requestAnimationFrame(tick);
        return () => cancelAnimationFrame(frame);
    }, [phase, scenario.score]);

    return <div role="tabpanel" id="scenario-panel" aria-labelledby={`scenario-tab-${scenario.temperature}`} className="p-5 sm:p-6">
        <div className="mb-5 flex items-center gap-3"><div className="flex h-9 w-9 items-center justify-center rounded-full bg-zinc-800 text-sm font-medium text-zinc-300">{scenario.initial}</div><div><p className="text-sm font-medium text-zinc-100">{scenario.name}</p><p className="text-xs text-zinc-500">{scenario.username}</p></div><Send className="ml-auto h-4 w-4 text-sky-400" /></div>
        <div className="min-h-[272px] space-y-4 sm:min-h-[245px]" aria-live="polite" aria-atomic="true">
            {phase >= 1 && <div className="mr-5 animate-[fade-up_400ms_ease-out_both] rounded-2xl rounded-tl-sm border border-zinc-700/50 bg-zinc-800/80 px-4 py-3"><p className="text-[13px] leading-relaxed text-zinc-300">{scenario.message}</p><p className="mt-2 text-right font-mono text-[10px] text-zinc-500">Telegram · сейчас</p></div>}
            {phase === 2 && <p className="flex items-center gap-2 py-3 text-xs text-orange-300"><Loader2 className="h-3.5 w-3.5 animate-spin" />AI сверяется с базой знаний...</p>}
            {phase >= 3 && <div className="ml-5 animate-[fade-up_400ms_ease-out_both] rounded-2xl rounded-tr-sm border border-orange-500/20 bg-orange-500/[0.06] px-4 py-3"><p className="mb-2 flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-widest text-orange-400"><Sparkles className="h-3 w-3" />LeadGuard AI</p><p className="text-[13px] leading-relaxed text-zinc-300">{scenario.reply}</p></div>}
            {phase === 0 && <p className="py-12 text-center text-xs text-zinc-600">Ожидаем входящее сообщение…</p>}
        </div>
        <div className="mt-5 border-t border-zinc-800 pt-5"><div className="flex items-center justify-between"><span className="font-mono text-[10px] uppercase tracking-widest text-zinc-500">Lead intelligence</span><span className={`rounded-md border px-2 py-1 text-[10px] font-semibold ${phase >= 3 ? scenario.color : 'border-zinc-800 text-zinc-500'}`}>{phase >= 3 ? scenario.temperature : 'Анализ'}</span></div>
            <div className="my-3 flex items-end gap-1"><span className="text-4xl font-semibold tabular-nums tracking-tight text-white" aria-hidden="true">{score}</span><span className="mb-1 text-sm text-zinc-600">/ 100</span><span className="ml-auto mb-1 text-xs text-zinc-500">Скоринг лида</span></div>
            <svg viewBox="0 0 400 5" className={`h-1.5 w-full ${scenario.bar}`} role="progressbar" aria-label="Скоринг лида" aria-valuemin={0} aria-valuemax={100} aria-valuenow={phase >= 3 ? scenario.score : 0}><rect width="400" height="5" rx="2.5" fill="#27272a" /><rect width={score * 4} height="5" rx="2.5" fill="currentColor" /></svg>
            <div className="mt-4 flex min-h-12 flex-wrap items-start gap-1.5">{phase >= 3 ? scenario.tags.map((tag) => <span key={tag} className="animate-[fade-up_400ms_ease-out_both] rounded-md border border-zinc-700/70 bg-zinc-800/40 px-2 py-1 font-mono text-[10px] text-zinc-400">{tag}</span>) : <span className="text-xs text-zinc-600">Извлекаем контакты и контекст</span>}</div>
        </div>
    </div>;
}

function Simulator() {
    const [selected, setSelected] = useState(0);
    const [replay, setReplay] = useState(0);
    function handleTabs(event: KeyboardEvent<HTMLButtonElement>, index: number) {
        let next = index;
        if (event.key === 'ArrowRight') next = (index + 1) % scenarios.length;
        else if (event.key === 'ArrowLeft') next = (index + scenarios.length - 1) % scenarios.length;
        else if (event.key === 'Home') next = 0;
        else if (event.key === 'End') next = scenarios.length - 1;
        else return;
        event.preventDefault();
        setSelected(next);
        event.currentTarget.parentElement?.querySelectorAll<HTMLButtonElement>('[role="tab"]')[next]?.focus();
    }
    return <div className="relative lg:ml-2">
        <div aria-hidden="true" className="pointer-events-none absolute -inset-16 -z-10 animate-[float-slow_12s_ease-in-out_infinite] rounded-full bg-[radial-gradient(ellipse_at_center,rgba(249,115,22,0.14),transparent_65%)] blur-2xl" />
        <div className="mb-3 flex items-center justify-between px-1 font-mono text-[10px] uppercase tracking-[0.15em] text-zinc-500"><span className="flex items-center gap-2"><span className="h-1.5 w-1.5 rounded-full bg-orange-400" />Interactive playground</span><span>Выберите сценарий ↓</span></div>
        <Card className="gap-0 overflow-hidden rounded-2xl border border-zinc-700/70 bg-[#101012] p-0 text-zinc-100 shadow-[0_32px_100px_-32px_rgba(0,0,0,0.9)]">
            <div className="grid grid-cols-3 border-b border-zinc-800 bg-zinc-900/70 p-1.5" role="tablist" aria-label="Сценарий квалификации">{scenarios.map((scenario, index) => <button key={scenario.temperature} type="button" role="tab" id={`scenario-tab-${scenario.temperature}`} aria-controls="scenario-panel" aria-selected={selected === index} tabIndex={selected === index ? 0 : -1} onKeyDown={(event) => handleTabs(event, index)} onClick={() => setSelected(index)} className={`rounded-lg px-1.5 py-2.5 text-[10px] font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-400 sm:text-xs ${selected === index ? 'bg-zinc-800 text-white shadow-sm ring-1 ring-zinc-700' : 'text-zinc-500 hover:bg-zinc-800/40 hover:text-zinc-300'}`}>{scenario.title}</button>)}</div>
            <ScenarioPlayback key={`${selected}-${replay}`} scenario={scenarios[selected]} />
            <div className="flex items-center justify-between gap-2 border-t border-zinc-800 px-5 py-3 text-[10px] text-zinc-500"><span className="flex items-center gap-1.5"><Terminal className="h-3 w-3" />Демо-сценарий · без API-вызовов</span><button type="button" onClick={() => setReplay((value) => value + 1)} className="flex items-center gap-1.5 rounded p-1 hover:text-orange-300 focus-visible:ring-2 focus-visible:ring-orange-400"><RotateCcw className="h-3 w-3" />Повторить</button></div>
        </Card>
    </div>;
}

export default function Welcome() {
    const [loggingIn, setLoggingIn] = useState(false);
    const [loginError, setLoginError] = useState('');
    const [copyState, setCopyState] = useState<'idle' | 'copied' | 'error'>('idle');
    const copyTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const [activeStep, setActiveStep] = useState(0);
    useEffect(() => () => { if (copyTimer.current) clearTimeout(copyTimer.current); }, []);

    function openDemo() {
        if (loggingIn) return;
        setLoggingIn(true);
        setLoginError('');
        router.post(route('login'), { email: 'owner@leadguard.demo', password: 'password' }, {
            preserveScroll: true,
            onError: () => setLoginError('Демо-вход недоступен. Проверьте, что демо-сидер запущен, или войдите со своим аккаунтом.'),
            onFinish: () => setLoggingIn(false),
        });
    }

    async function copyCredentials() {
        if (copyTimer.current) clearTimeout(copyTimer.current);
        try {
            await navigator.clipboard.writeText('owner@leadguard.demo\npassword');
            setCopyState('copied');
        } catch { setCopyState('error'); }
        copyTimer.current = setTimeout(() => setCopyState('idle'), 3000);
    }

    return <div className="leadguard-landing min-h-screen overflow-x-clip bg-[#09090B] font-sans text-zinc-100 selection:bg-orange-500/30">
        <Head title="LeadGuard AI — от сообщения к готовому лиду"><meta name="description" content="Квалификация заявок в Telegram: база знаний, скоринг, контакты и уведомления менеджеру. Попробуйте интерактивное демо LeadGuard AI." /></Head>
        <a href="#main" className="sr-only z-[60] rounded-lg bg-orange-400 p-3 text-zinc-950 focus:not-sr-only focus:fixed focus:left-4 focus:top-20">Перейти к содержимому</a>
        <header className="fixed inset-x-0 top-0 z-50 border-b border-zinc-800/80 bg-zinc-950/75 backdrop-blur-md"><nav aria-label="Основная навигация" className="mx-auto flex h-[76px] max-w-7xl items-center justify-between gap-4 px-5 lg:px-8"><Link href="/" aria-label="LeadGuard AI — главная"><ApplicationLogo variant="dark" className="h-9 w-44 sm:w-48" /></Link><div className="hidden items-center gap-7 text-xs text-zinc-400 lg:flex"><a href="#pipeline" className="transition-colors hover:text-white">Как это работает</a><a href="#features" className="transition-colors hover:text-white">Возможности</a><a href="#demo" className="transition-colors hover:text-white">Демо</a></div><div className="flex items-center gap-4 text-xs font-medium"><Link href={route('login')} className="text-zinc-300 hover:text-orange-300">Войти</Link><Link href={route('register')} className="hidden rounded-lg border border-zinc-300 bg-zinc-100 px-4 py-2.5 text-zinc-950 transition-colors hover:bg-white sm:block">Создать аккаунт</Link></div></nav></header>
        <main id="main">
            <section className="relative isolate pt-36 lg:pt-44">
                <div aria-hidden="true" className="pointer-events-none absolute inset-0 -z-20 bg-[linear-gradient(rgba(255,255,255,0.035)_1px,transparent_1px),linear-gradient(90deg,rgba(255,255,255,0.035)_1px,transparent_1px)] bg-[size:56px_56px] [mask-image:radial-gradient(ellipse_at_50%_35%,black,transparent_75%)]" />
                <div className="mx-auto grid max-w-7xl items-center gap-16 px-5 pb-20 lg:grid-cols-[1.05fr_1fr] lg:gap-12 lg:px-8 lg:pb-28">
                    <div className="animate-[fade-up_800ms_ease-out_both]">
                        <span className="inline-flex items-center gap-2.5 rounded-full border border-orange-500/20 bg-orange-500/5 px-3 py-1.5 font-mono text-[10px] tracking-wide text-orange-200/80"><span className="relative flex h-1.5 w-1.5"><span className="absolute inset-0 animate-ping rounded-full bg-orange-400 opacity-50" /><span className="relative h-1.5 w-1.5 rounded-full bg-orange-400" /></span>Open-Core AI Pipeline · v1.0<ChevronRight className="h-3 w-3" /></span>
                        <h1 className="mt-7 text-[2.65rem] font-medium leading-[1.08] tracking-[-0.055em] sm:text-6xl xl:text-[4.5rem]">Каждый диалог.<br />На шаг ближе<br /><span className="bg-gradient-to-r from-orange-200 via-orange-400 to-orange-600 bg-clip-text text-transparent">к новому клиенту.</span></h1>
                        <p className="mt-7 max-w-md text-base leading-7 text-zinc-400">Ваш AI-агент в Telegram. Отвечает по базе знаний, извлекает контакты и бюджет. Менеджеру остаётся главное — закрыть сделку.</p>
                        <div className="mt-8 flex flex-wrap gap-3"><Button className={primaryButton} disabled={loggingIn} onClick={openDemo}>{loggingIn ? <Loader2 className="h-4 w-4 animate-spin" /> : <Zap className="h-4 w-4" />}{loggingIn ? 'Открываем демо…' : 'Запустить демо в 1 клик'}</Button><Link href={route('register')} className="inline-flex h-12 items-center gap-2 rounded-xl border border-zinc-700 bg-zinc-900/50 px-4 text-sm text-zinc-300 transition-colors hover:border-zinc-500 hover:text-white">Регистрация компании<ArrowUpRight className="h-4 w-4" /></Link></div>
                        <p className="mt-5 flex items-center gap-2 text-[11px] text-zinc-500"><Check className="h-3.5 w-3.5 text-zinc-500" />Без настройки API<span className="text-zinc-700">/</span>Без реальных списаний</p>
                        {loginError && <p role="alert" className="mt-4 max-w-md rounded-lg border border-red-500/30 bg-red-500/10 p-3 text-xs text-red-200">{loginError}</p>}
                        <div className="mt-12 flex items-center gap-5 font-mono text-[10px] uppercase tracking-widest text-zinc-600"><span>Telegram</span><span className="h-3 border-l border-zinc-800" /><span>Redis</span><span className="h-3 border-l border-zinc-800" /><span>Laravel + React</span></div>
                    </div>
                    <div className="animate-[fade-up_900ms_ease-out_both]"><Simulator /></div>
                </div>
            </section>

            <section id="pipeline" className="scroll-mt-28 border-y border-zinc-800/70 bg-zinc-900/20 py-20">
                <div className="mx-auto max-w-7xl px-5 lg:px-8"><div className="mb-10 flex flex-wrap items-end justify-between gap-5"><div><p className="mb-3 font-mono text-[10px] uppercase tracking-[0.2em] text-orange-400">01 / Under the hood</p><h2 className="text-3xl font-medium tracking-tight sm:text-4xl">Живой пайплайн обработки</h2></div><p className="max-w-xs text-sm leading-6 text-zinc-500">От первого сообщения до уведомления.<br />Нажмите на этап, чтобы заглянуть внутрь.</p></div>
                    <div className="relative"><div aria-hidden="true" className="absolute inset-x-8 top-14 hidden h-px overflow-hidden bg-zinc-700 lg:block"><div className="h-full w-1/6 animate-[pulse-beam_5s_linear_infinite] bg-gradient-to-r from-transparent via-orange-400 to-transparent shadow-[0_0_12px_#f97316]" /></div><div className="relative grid gap-4 sm:grid-cols-2 lg:grid-cols-4">{steps.map(({ icon: Icon, name, label }, index) => <button key={name} type="button" onClick={() => setActiveStep(index)} aria-pressed={activeStep === index} aria-controls="pipeline-detail" className={`group rounded-2xl border bg-[#101012] p-5 text-left transition-all duration-300 hover:-translate-y-1 hover:border-orange-500/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-400 ${activeStep === index ? 'border-orange-500/40 shadow-[0_0_28px_-14px_#f97316]' : 'border-zinc-800'}`}><div className="mb-6 flex items-center justify-between"><span className={`flex h-10 w-10 items-center justify-center rounded-xl border ${activeStep === index ? 'border-orange-500/20 bg-orange-500/10 text-orange-400' : 'border-zinc-800 bg-zinc-900 text-zinc-500'}`}><Icon className="h-4 w-4" /></span><span className="font-mono text-[10px] text-zinc-600">0{index + 1}</span></div><h3 className="text-sm font-medium text-zinc-200">{name}</h3><p className="mt-2 text-xs text-zinc-500">{label}</p></button>)}</div></div>
                    <div id="pipeline-detail" className="mt-5 flex min-h-24 flex-col justify-center gap-3 rounded-xl border border-zinc-800/70 bg-zinc-950/50 px-5 py-4 sm:flex-row sm:items-center sm:justify-between" aria-live="polite"><p className="max-w-2xl text-sm leading-6 text-zinc-400">{steps[activeStep].detail}</p><code className="flex shrink-0 items-center gap-2 text-[10px] text-orange-300/70"><Terminal className="h-3.5 w-3.5" />{steps[activeStep].code}</code></div>
                </div>
            </section>

            <section id="features" className="mx-auto max-w-7xl scroll-mt-20 px-5 py-20 lg:px-8 lg:py-24">
                <p className="mb-3 font-mono text-[10px] uppercase tracking-[0.2em] text-orange-400">02 / Built for real work</p><h2 className="text-3xl font-medium tracking-tight sm:text-4xl">Снаружи — просто.<br /><span className="text-zinc-500">Внутри — всё под контролем.</span></h2>
                <div className="mt-10 grid gap-4 md:grid-cols-3">
                    <Card className="group gap-0 rounded-2xl border border-zinc-800 bg-zinc-900/40 p-7 text-zinc-200 transition-all duration-300 hover:border-orange-500/50 md:col-span-2"><div className="flex items-center justify-between"><Zap className="h-5 w-5 text-orange-400" /><span className="rounded-full border border-zinc-800 px-2 py-1 font-mono text-[9px] uppercase tracking-widest text-zinc-500">Целевая метрика</span></div><p className="mt-8 text-6xl font-medium tracking-tighter text-zinc-100 sm:text-7xl">&lt; 1.2 <span className="text-3xl text-zinc-600">сек</span></p><h3 className="mt-5 text-lg font-medium">Быстрее, чем клиент успеет уйти</h3><p className="mt-2 max-w-md text-sm leading-6 text-zinc-500">Очередь освобождает HTTP-запрос от анализа. Фактическое время ответа зависит от модели и инфраструктуры.</p><div aria-hidden="true" className="mt-7 flex h-10 items-end gap-1.5">{[15, 25, 45, 35, 70, 50, 90, 65, 45, 35, 60, 30, 20, 15].map((height, index) => <svg key={index} viewBox="0 0 8 100" className="h-10 w-full"><rect x="0" y={100 - height} width="8" height={height} rx="2" className={index > 9 ? 'fill-orange-400/70' : 'fill-zinc-700'} /></svg>)}</div></Card>
                    <Card className="gap-0 rounded-2xl border border-zinc-800 bg-zinc-900/40 p-7 text-zinc-200 transition-all duration-300 hover:border-orange-500/50"><Fingerprint className="h-5 w-5 text-zinc-400" /><div className="my-8 space-y-2" aria-hidden="true">{['workspace_01', 'workspace_02', 'workspace_03'].map((name, index) => <div key={name} className={`flex items-center justify-between rounded-lg border p-3 font-mono text-[10px] ${index === 1 ? 'border-orange-500/25 bg-orange-500/5 text-orange-300' : 'border-zinc-800 text-zinc-600'}`}><span className="flex items-center gap-2"><Database className="h-3 w-3" />{name}</span><span>изолирован</span></div>)}</div><h3 className="text-lg font-medium">Ваши данные. Ваш контур.</h3><p className="mt-2 text-sm leading-6 text-zinc-500">Multi-Tenant изоляция по workspace — в интерфейсе, запросах и фоновых задачах.</p></Card>
                    <Card className="gap-0 rounded-2xl border border-zinc-800 bg-zinc-900/40 p-7 text-zinc-200 transition-all duration-300 hover:border-orange-500/50"><GitBranch className="h-5 w-5 text-zinc-400" /><p className="mb-5 mt-8 font-mono text-xs leading-7 text-zinc-500"><span className="text-orange-300">interface</span> LeadAnalyzer<br /><span className="text-zinc-600">↳</span> Demo / Private AI</p><h3 className="text-lg font-medium">Открытый продукт.<br />Независимое AI-ядро.</h3><p className="mt-3 text-sm leading-6 text-zinc-500">Open-Core архитектура: меняйте анализатор через контракт, сохраняя продуктовый пайплайн.</p></Card>
                    <Card className="gap-0 rounded-2xl border border-zinc-800 bg-zinc-900/40 p-7 text-zinc-200 transition-all duration-300 hover:border-orange-500/50 md:col-span-2"><div className="flex items-center justify-between"><Radio className="h-5 w-5 text-orange-400" /><span className="font-mono text-[9px] uppercase tracking-widest text-zinc-600">Billing integrity</span></div><div className="my-8 flex flex-wrap items-center gap-3 font-mono text-xs"><span className="rounded-lg border border-zinc-700 bg-zinc-800/40 px-4 py-3 text-zinc-400">webhook × 3</span><ArrowRight className="h-4 w-4 text-zinc-600" /><span className="rounded-lg border border-orange-500/25 bg-orange-500/5 px-4 py-3 text-orange-300">1 активация</span></div><h3 className="text-lg font-medium">Повтор уведомления ≠ повтор оплаты</h3><p className="mt-3 max-w-lg text-sm leading-6 text-zinc-500">Транзакции и блокировки записей защищают подписку от повторной активации. Демо-шлюз позволяет пройти оплату без реальных списаний.</p></Card>
                </div>
            </section>

            <section id="demo" className="mx-auto max-w-7xl scroll-mt-24 px-5 pb-20 lg:px-8"><div className="relative overflow-hidden rounded-3xl bg-gradient-to-br from-orange-400/60 via-zinc-700/70 to-zinc-800 p-px"><div className="relative rounded-[23px] bg-[#0d0d0f] p-7 sm:p-12"><div aria-hidden="true" className="pointer-events-none absolute inset-0 rounded-[23px] bg-[radial-gradient(ellipse_at_90%_0%,rgba(249,115,22,0.12),transparent_60%)]" /><div className="relative grid items-center gap-10 lg:grid-cols-[1fr_auto]"><div><p className="mb-4 font-mono text-[10px] uppercase tracking-[0.2em] text-orange-400">03 / Take it for a spin</p><h2 className="text-3xl font-medium tracking-tight sm:text-4xl">Не представляйте.<br />Попробуйте.</h2><p className="mt-4 max-w-md text-sm leading-6 text-zinc-500">Компания «Вектор», семь лидов, живые переписки и демо-оплата. Всё готово для знакомства с продуктом после запуска сидера.</p><Button className={`${primaryButton} mt-6`} disabled={loggingIn} onClick={openDemo}>{loggingIn ? <Loader2 className="h-4 w-4 animate-spin" /> : <ArrowUpRight className="h-4 w-4" />}{loggingIn ? 'Открываем демо…' : 'Войти в демо-кабинет'}</Button>{loginError && <p role="alert" className="mt-3 max-w-md text-xs text-red-300">{loginError}</p>}</div><div className="rounded-2xl border border-zinc-800 bg-zinc-950/70 p-5 lg:min-w-[310px]"><div className="mb-5 flex items-center justify-between"><span className="font-mono text-[10px] uppercase tracking-widest text-zinc-500">Demo credentials</span><BookOpen className="h-3.5 w-3.5 text-zinc-600" /></div><p className="mb-1 text-[10px] text-zinc-600">Электронная почта</p><code className="break-all text-sm text-zinc-300">owner@leadguard.demo</code><p className="mb-1 mt-4 text-[10px] text-zinc-600">Пароль</p><code className="text-sm text-zinc-300">password</code><div className="relative mt-5 border-t border-zinc-800 pt-4"><button type="button" onClick={copyCredentials} className="flex w-full items-center justify-center gap-2 rounded-lg border border-zinc-700 bg-zinc-800/30 px-3 py-2 text-xs text-zinc-400 transition-colors hover:border-orange-500/40 hover:text-orange-300 focus-visible:ring-2 focus-visible:ring-orange-400">{copyState === 'copied' ? <Check className="h-3.5 w-3.5" /> : <Copy className="h-3.5 w-3.5" />}Скопировать данные</button><div role="status" className="absolute bottom-full left-0 right-0 mb-1 text-center text-xs">{copyState === 'copied' && <span className="inline-block animate-[fade-up_200ms_ease-out_both] rounded-lg border border-orange-500/30 bg-zinc-900 px-3 py-2 text-orange-200 shadow-xl">Скопировано</span>}{copyState === 'error' && <span className="text-amber-300">Скопируйте данные вручную</span>}</div></div></div></div></div></div></section>
        </main>
        <footer className="border-t border-zinc-800/70"><div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-5 px-5 py-8 lg:px-8"><ApplicationLogo variant="dark" className="h-7 w-36" /><p className="text-[11px] text-zinc-600">LeadGuard AI · Open-Core B2B SaaS · Демо-проект</p><a href="#main" className="flex items-center gap-2 text-xs text-zinc-500 hover:text-orange-300">К началу<ArrowDown className="h-3 w-3 rotate-180" /></a></div></footer>
    </div>;
}
