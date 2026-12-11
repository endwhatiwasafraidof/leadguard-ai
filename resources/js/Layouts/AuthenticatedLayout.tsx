import { ApplicationLogo } from '@/Components/ApplicationLogo';
import Dropdown from '@/Components/Dropdown';
import { Button } from '@/Components/ui/button';
import { planLabel } from '@/lib/billing';
import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, Menu, X } from 'lucide-react';
import { useState, type PropsWithChildren, type ReactNode } from 'react';

export default function Authenticated({ header, children }: PropsWithChildren<{ header?: ReactNode }>) {
    const { auth: { user }, flash, subscription, workspace } = usePage().props;
    const [mobileOpen, setMobileOpen] = useState(false);
    const navigation = [
        { name: 'dashboard', label: 'Дашборд' },
        { name: 'knowledge-base.index', label: 'База знаний' },
        { name: 'integrations.telegram.index', label: 'Telegram-бот' },
        { name: 'billing.index', label: 'Тарифы и оплата' },
    ];
    return <div className="min-h-screen bg-zinc-950 text-zinc-100 selection:bg-orange-500/30">
        <nav aria-label="Навигация кабинета" className="sticky top-0 z-30 border-b border-zinc-800/80 bg-zinc-950/80 backdrop-blur-md">
            <div className="mx-auto flex h-20 max-w-[1440px] items-center justify-between gap-4 px-4 sm:px-6">
                <Link href="/" aria-label="LeadGuard AI — главная"><ApplicationLogo variant="dark" className="h-9 w-40 xl:w-44" /></Link>
                <div className="hidden h-full items-stretch gap-5 xl:flex">{navigation.map((item) => <Link key={item.name} href={route(item.name)} aria-current={route().current(item.name) ? 'page' : undefined} className={`inline-flex items-center border-b-2 text-sm transition-colors ${route().current(item.name) ? 'border-orange-500 text-white' : 'border-transparent text-zinc-500 hover:text-zinc-200'}`}>{item.label}</Link>)}</div>
                <div className="flex items-center gap-3">
                    <Link href={route('billing.index')} className="hidden rounded-full border border-orange-500/20 bg-orange-500/5 px-3 py-1.5 font-mono text-[10px] text-orange-200 sm:block">{planLabel(subscription?.plan ?? workspace?.plan)} · {subscription?.leads_used ?? 0}/{subscription?.leads_limit ?? 0}</Link>
                    <div className="hidden xl:block"><Dropdown><Dropdown.Trigger><button type="button" className="flex max-w-48 items-center gap-2 rounded-lg border border-zinc-800 bg-zinc-900 px-3 py-2 text-sm text-zinc-300 hover:border-orange-500/40"><span className="truncate">{user.name}</span><ChevronDown className="h-3 w-3 shrink-0" /></button></Dropdown.Trigger><Dropdown.Content><Dropdown.Link href={route('profile.edit')}>Настройки компании</Dropdown.Link><Dropdown.Link href={route('logout')} method="post" as="button">Выйти</Dropdown.Link></Dropdown.Content></Dropdown></div>
                    <Button variant="outline" className="xl:hidden" aria-label="Меню кабинета" aria-expanded={mobileOpen} aria-controls="mobile-nav" onClick={() => setMobileOpen(!mobileOpen)}>{mobileOpen ? <X className="h-4 w-4" /> : <Menu className="h-4 w-4" />}</Button>
                </div>
            </div>
            {mobileOpen && <div id="mobile-nav" className="space-y-1 border-t border-zinc-800 p-4 xl:hidden">{navigation.map((item) => <Link key={item.name} href={route(item.name)} className={`block rounded-lg border-l-2 px-3 py-2 text-sm ${route().current(item.name) ? 'border-orange-500 bg-orange-500/10 text-white' : 'border-transparent text-zinc-400'}`}>{item.label}</Link>)}<Link href={route('profile.edit')} className="block px-3 py-2 text-sm text-zinc-400">Настройки компании</Link><Link href={route('logout')} method="post" as="button" className="block px-3 py-2 text-sm text-zinc-400">Выйти</Link></div>}
        </nav>
        {header && <header className="border-b border-zinc-800 bg-zinc-900/30"><div className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">{header}</div></header>}
        <main>{(flash.success || flash.error) && <div className="mx-auto max-w-7xl space-y-2 px-4 pt-5 sm:px-6 lg:px-8">{flash.success && <p role="status" className="rounded-xl border border-emerald-500/25 bg-emerald-500/10 p-4 text-sm text-emerald-200">{flash.success}</p>}{flash.error && <p role="alert" className="rounded-xl border border-red-500/25 bg-red-500/10 p-4 text-sm text-red-200">{flash.error}</p>}</div>}{children}</main>
    </div>;
}
