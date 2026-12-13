import { useEffect, useId, useState } from 'react';
import { Bot, Check, Play, RotateCcw, Send } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Initials, LeadSignal } from '@/Components/LeadSignal';
import type { LeadTemperature } from '@/types/models';

type Scenario = {
    title: string;
    name: string;
    message: string;
    facts: [string, string, string];
    reply: string;
    score: number;
    temperature: LeadTemperature;
    outcome: string;
};

const examples: Scenario[] = [
    {
        title: 'Лендинг', name: 'Дмитрий Соколов',
        message: 'Нужен лендинг для строительной компании. Бюджет 90 000 ₽, запуск через 3 недели. Телефон +7 913 555-34-12.',
        facts: ['Лендинг', '90 000 ₽', '3 недели'],
        reply: 'Лендинг стоит от 65 000 ₽. Передаю ваш номер и пожелания менеджеру.',
        score: 92, temperature: 'hot', outcome: 'Передан менеджеру',
    },
    {
        title: 'Telegram-бот', name: 'Елена Морозова',
        message: 'Делаете ботов для записи на консультации? Бюджет около 60 000 ₽. Пока сравниваем варианты.',
        facts: ['Бот для записи', '60 000 ₽', 'Не указан'],
        reply: 'Да, делаем ботов от 45 000 ₽. Когда хотите запустить запись?',
        score: 54, temperature: 'warm', outcome: 'Уточняем задачу',
    },
    {
        title: 'Рассылка', name: 'Рекламная рассылка',
        message: 'Раскрутка каналов! Быстрый заработок без вложений, тысячи подписчиков за один день. Пишите в личку!',
        facts: ['Реклама', 'Не указан', 'Не указан'],
        reply: 'Здесь принимают заявки на разработку сайтов и ботов. Спасибо за обращение!',
        score: 5, temperature: 'spam', outcome: 'Без уведомления',
    },
];

// Each crossing marks the next fact in the local analysis.
function SignalTrace({ phase, variant }: { phase: number; variant: number }) {
    const id = useId();
    const amplitude = [0.85, 0.68, 0.4][variant];
    return (
        <svg aria-hidden className="block h-24 w-full sm:h-28" viewBox="0 0 600 120" preserveAspectRatio="none">
            <defs>
                <linearGradient id={id}>
                    <stop stopColor="#ff864b" stopOpacity=".08" />
                    <stop offset=".23" stopColor="#ff8745" />
                    <stop offset=".52" stopColor="#ffc28e" />
                    <stop offset=".78" stopColor="#ff7138" />
                    <stop offset="1" stopColor="#ff8d4c" stopOpacity=".06" />
                </linearGradient>
            </defs>
            {Array.from({ length: 41 }, (_, i) => <path key={i} d={`M${i * 15} 5v110`} stroke="#fff" strokeDasharray="1 7" opacity=".14" />)}
            {Array.from({ length: 30 }, (_, i) => {
                const t = i / 29;
                const wave = (v: number) => 60 + v * amplitude;
                return <path key={i} fill="none" stroke={`url(#${id})`} strokeWidth=".95" opacity={0.38 + t * 0.45}
                    d={`M0 ${wave(14 - 34*t)} Q60 ${wave(38*t - 18)} 100 60
                        C160 ${wave(40 - 140*t)} 185 ${wave(-72 + 195*t)} 300 60
                        C365 ${wave(40 - 170*t)} 410 ${wave(112 - 172*t)} 500 60
                        Q555 ${wave(54*t - 25)} 600 ${wave(6 - 20*t)}`} />;
            })}
            {[100, 300, 500].map((x, i) => (
                <g key={x}>
                    <path d={`M${x} 60v60`} stroke="#f39660" strokeDasharray="2 4" opacity=".5" />
                    <circle cx={x} cy="60" r="8" fill="#211e1a" stroke="#f79961" />
                    <circle cx={x} cy="60" r={phase > i ? 5 : 2.5} fill={phase > i ? '#ff985d' : '#ffe4cf'} />
                </g>
            ))}
        </svg>
    );
}

export function SignalDemo() {
    const [index, setIndex] = useState(0);
    const [run, setRun] = useState(0);
    const [phase, setPhase] = useState(0);
    const scenario = examples[index];
    const done = phase === 5;
    const running = run > 0 && !done;

    useEffect(() => {
        if (!run) return;
        const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
        if (motion.matches) { setPhase(5); return; }
        const timers = [230, 550, 870, 1250, 1800].map((delay, step) =>
            window.setTimeout(() => setPhase(step + 1), delay),
        );
        const stop = () => timers.forEach(timer => window.clearTimeout(timer));
        const finish = () => { if (motion.matches) { stop(); setPhase(5); } };
        motion.addEventListener('change', finish);
        return () => { stop(); motion.removeEventListener('change', finish); };
    }, [index, run]);

    return (
        <section id="analysis" aria-label="Демонстрация разбора заявки" className="scroll-mt-6 overflow-hidden rounded-2xl border border-[#413a33] bg-panel shadow-xl">
            <div className="flex items-center justify-between gap-2 px-4 pt-5 sm:px-7 sm:pt-6">
                <h2 className="text-base font-semibold tracking-tight sm:text-lg">Разбор заявки</h2>
                <span className="flex items-center gap-2 text-xs text-ash"><span className="size-1.5 rounded-full bg-copper" />Демонстрация</span>
            </div>
            <div role="group" aria-label="Сценарий" className="mx-4 mt-4 flex gap-1 rounded-lg bg-graphite p-1 sm:mx-7">
                {examples.map(({ title }, i) => (
                    <button key={title} type="button" aria-pressed={i === index}
                        className="min-h-9 grow rounded-md px-1 text-xs font-medium text-ash transition-colors hover:text-white aria-pressed:bg-[#353330] aria-pressed:text-white sm:text-sm"
                        onClick={() => { setIndex(i); setRun(0); setPhase(0); }}>
                        {title}
                    </button>
                ))}
            </div>
            <div className="mx-4 mt-6 flex items-start gap-3 sm:mx-7">
                <Initials name={scenario.name} />
                <div>
                    <div className="flex flex-wrap items-center gap-2 text-sm font-semibold">{scenario.name}<Send aria-label="Telegram" className="size-3.5 text-ash" /></div>
                    <p className="mt-1.5 min-h-[6.875rem] text-sm leading-[1.375rem] text-[#dedbd6] sm:min-h-[4.125rem] lg:min-h-[5.5rem] xl:min-h-[4.125rem]">{scenario.message}</p>
                </div>
            </div>
            <SignalTrace phase={phase} variant={index} />
            <dl className="grid grid-cols-3 text-center">
                {['Запрос', 'Бюджет', 'Срок'].map((label, i) => (
                    <div key={label}>
                        <dt className="text-xs text-ash">{label}</dt>
                        <dd className="mt-1 min-h-9 text-xs font-semibold sm:min-h-5 sm:text-sm">
                            {phase > i ? <span className="motion-safe:animate-in motion-safe:fade-in">{scenario.facts[i]}</span> : <span className="text-ash">—</span>}
                        </dd>
                    </div>
                ))}
            </dl>
            <div aria-live="polite" aria-atomic="true" className="mx-4 mt-4 flex min-h-24 items-start gap-3 border-t py-4 text-sm leading-5 sm:mx-7 sm:mt-6 sm:min-h-20">
                <Bot className="size-5 shrink-0 text-copper" />
                {phase >= 4 ? <p><span className="sr-only">Ответ бота. </span>{scenario.reply}</p>
                    : <p className="text-ash">{running ? 'Идёт разбор. Оценка ещё не готова.' : 'Разберите пример в браузере. Данные не отправляются, квота не расходуется.'}</p>}
            </div>
            <div className="flex min-h-[100px] items-center justify-between gap-2 bg-[#232220] px-4 py-3 sm:min-h-[78px] sm:px-7">
                <div role="status" className="flex flex-col gap-1 sm:flex-row sm:flex-wrap sm:items-center sm:gap-3">
                    {done ? <><LeadSignal {...scenario} /><span className="inline-flex items-center gap-1.5 text-xs text-ash"><Check className="size-4" />{scenario.outcome}</span></>
                        : <span className="text-xs text-ash sm:text-sm">{running ? 'Анализ…' : 'Скоринг — / 100'}</span>}
                </div>
                <Button variant="outline" aria-disabled={running} className="h-10 gap-2 border-[#66503c] px-3 text-xs text-copper hover:text-orange-200 aria-disabled:opacity-70 sm:px-5 sm:text-sm"
                    onClick={() => { if (!running) { setPhase(0); setRun(value => value + 1); } }}>
                    {done ? <RotateCcw /> : <Play />}{done ? 'Повторить' : 'Разобрать заявку'}
                </Button>
            </div>
        </section>
    );
}
