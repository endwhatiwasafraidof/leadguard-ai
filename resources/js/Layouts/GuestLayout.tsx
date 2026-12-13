import { ApplicationLogo } from '@/Components/ApplicationLogo';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, CheckCheck, Send } from 'lucide-react';
import { useId, type PropsWithChildren, type ReactNode } from 'react';

function Example() {
    const gradient = useId();
    return (
        <aside aria-label="Демонстрационный пример" className="hidden max-w-[31rem] @min-[64rem]:block">
            <p className="flex items-center gap-2 text-sm text-ash">
                <span className="size-1.5 rounded-full bg-copper" />Демонстрационный пример
            </p>
            <h2 className="mt-5 text-[clamp(2.75rem,4vw,3.75rem)] leading-[1.06] font-semibold tracking-[-0.055em]">
                От сообщения<br /><span className="text-copper">до заявки.</span>
            </h2>
            <div className="mt-9 flex items-start gap-4">
                <span className="grid size-10 shrink-0 place-items-center rounded-full bg-raised">
                    <Send className="size-5 text-copper" aria-hidden />
                </span>
                <div>
                    <p className="text-sm font-medium text-ash">Сообщение в Telegram</p>
                    <p className="mt-1.5 max-w-sm text-lg leading-7">
                        Нужен лендинг. Бюджет 90 000 ₽.<br />
                        Мой номер — <span className="whitespace-nowrap">+7 ••• •••-••-••.</span>
                    </p>
                </div>
            </div>

            <svg aria-hidden className="mt-3 h-24 w-full" viewBox="0 0 480 96" preserveAspectRatio="none" fill="none">
                <defs>
                    <linearGradient id={gradient}>
                        <stop stopColor="#ff985d" stopOpacity=".02" />
                        <stop offset=".28" stopColor="#ff985d" />
                        <stop offset=".55" stopColor="#ffd1a4" />
                        <stop offset=".8" stopColor="#fb813f" />
                        <stop offset="1" stopColor="#ff985d" stopOpacity=".02" />
                    </linearGradient>
                </defs>
                {Array.from({ length: 25 }, (_, i) => (
                    <path key={i} stroke={`url(#${gradient})`} strokeWidth=".95" opacity=".7"
                        d={`M0 ${31 + i} Q60 ${70 - i * 2.2} 120 44 C190 ${-45 + i * 5} 278 ${135 - i * 6} 360 44 Q425 ${12 + i * 3} 480 ${56 - i}`} />
                ))}
                {[120, 360].map(x => (
                    <g key={x}>
                        <path d={`M${x} 44V96`} stroke="#ff985d" strokeDasharray="2 4" opacity=".55" />
                        <circle cx={x} cy="44" r="7" stroke="#ff985d" fill="#121211" />
                        <circle cx={x} cy="44" r="3" fill="#ff985d" />
                    </g>
                ))}
            </svg>
            <dl className="mt-1 grid grid-cols-2 text-center">
                <div><dt className="text-sm text-ash">Телефон</dt><dd className="mt-1 font-medium">+7 ••• •••-••-••</dd></div>
                <div><dt className="text-sm text-ash">Бюджет</dt><dd className="mt-1 font-medium tabular-nums">90 000 ₽</dd></div>
            </dl>
            <p className="mt-6 flex items-center justify-center gap-2 border-t pt-5 text-sm text-ash">
                <CheckCheck aria-hidden className="size-5 text-copper" />Заявка передана менеджеру
            </p>
        </aside>
    );
}

type GuestProps = PropsWithChildren<{
    title: string;
    description: string;
    footer?: ReactNode;
}>;

export function GuestLayout({ title, description, footer, children }: GuestProps) {
    return (
        <div className="signal @container flex min-h-dvh flex-col bg-graphite text-[#f6f4ee] selection:bg-copper/30">
            <Head title={title} />
            <header className="border-b">
                <div className="mx-auto flex min-h-16 max-w-[1320px] flex-wrap items-center justify-between gap-3 px-5 sm:min-h-20 sm:px-8 lg:px-12">
                    <Link href="/" aria-label="LeadGuard AI — главная"><ApplicationLogo variant="dark" className="w-36 max-w-[45vw] sm:w-44" /></Link>
                    <Link href="/" className="flex min-h-10 items-center gap-2 rounded text-sm text-ash hover:text-white">
                        <ArrowLeft className="size-4" aria-hidden />На главную
                    </Link>
                </div>
            </header>
            <main className="mx-auto grid w-full max-w-[76rem] flex-1 grid-cols-1 items-start gap-12 px-5 py-8 @min-[40rem]:items-center @min-[40rem]:px-10 @min-[40rem]:py-12 @min-[64rem]:grid-cols-[1fr_minmax(26rem,0.92fr)] @min-[64rem]:gap-20 @min-[64rem]:px-12 @min-[80rem]:gap-32">
                <Example />
                <section aria-labelledby="auth-heading" className="mx-auto w-full max-w-[30rem] min-w-0 wrap-anywhere @min-[40rem]:rounded-2xl @min-[40rem]:border @min-[40rem]:bg-panel @min-[40rem]:p-9">
                    <h1 id="auth-heading" className="text-[1.75rem] leading-tight font-semibold tracking-[-0.04em] sm:text-[2rem]">{title}</h1>
                    <p className="mt-2 mb-6 text-sm leading-6 text-ash">{description}</p>
                    {children}
                    {footer && <div className="mt-6 border-t pt-5 text-center text-sm leading-6 text-ash">{footer}</div>}
                </section>
            </main>
        </div>
    );
}
