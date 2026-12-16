import type { PropsWithChildren, ReactNode } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Menu, MenuButton, MenuItem, MenuItems } from '@headlessui/react';
import { BookOpen, Building2, ChevronsUpDown, CreditCard, Inbox, LogOut, Menu as MenuIcon, Send, Settings2 } from 'lucide-react';
import { ApplicationLogo } from '@/Components/ApplicationLogo';
import { Initials } from '@/Components/LeadSignal';
import { Button } from '@/Components/ui/button';
import { Sheet, SheetContent, SheetTitle, SheetTrigger } from '@/Components/ui/sheet';
import { planLabel } from '@/lib/billing';

const navigation = [
    { name: 'dashboard', label: 'Входящие', icon: Inbox },
    { name: 'knowledge-base.index', label: 'База знаний', icon: BookOpen },
    { name: 'integrations.telegram.index', label: 'Telegram', icon: Send },
    { name: 'billing.index', label: 'Тариф и оплата', icon: CreditCard },
    { name: 'profile.edit', label: 'Профиль и компания', icon: Settings2 },
];

function Sidebar() {
    const { workspace, subscription, auth: { user } } = usePage().props;
    const owner = user.role === 'owner' && workspace !== null;
    return (
        <div className="flex min-h-full flex-col px-4 py-6">
            <Link href="/" aria-label="LeadGuard AI — главная" className="ml-2 w-fit"><ApplicationLogo variant="dark" className="w-40" /></Link>
            {workspace && <div className="mt-8 flex items-center gap-3 border-y px-2 py-4">
                <Building2 className="size-5 shrink-0 text-ash" />
                <p className="text-sm leading-5 font-medium wrap-anywhere">{workspace.name}</p>
            </div>}
            <nav aria-label="Навигация кабинета" className="my-6 space-y-1">
                {navigation.filter(item => owner || !['integrations.telegram.index', 'billing.index'].includes(item.name)).map(({ name, label, icon: Icon }) => (
                    <Link key={name} href={route(name)} aria-current={route().current(name) ? 'page' : undefined}
                        className="flex items-center gap-3 rounded-lg px-3 py-3 text-sm font-medium text-ash transition-colors hover:bg-raised hover:text-white aria-[current=page]:bg-[#382b22] aria-[current=page]:text-copper">
                        <Icon className="size-[18px]" />{label}
                    </Link>
                ))}
            </nav>
            <div className="mt-auto">
                {owner && <Link href={route('billing.index')} className="mb-4 block rounded-lg px-3 py-4 text-sm hover:bg-raised">
                    <div className="flex items-center justify-between gap-2">
                        <span className="wrap-anywhere">{subscription ? `Тариф ${planLabel(subscription.plan)}` : 'Нет активной подписки'}</span>
                        <CreditCard className="size-4 shrink-0 text-ash" />
                    </div>
                    {subscription && <>
                        <progress aria-label="Использованная квота лидов" className="my-2 block h-1.5 w-full overflow-hidden rounded-full bg-line accent-copper [&::-webkit-progress-bar]:bg-line [&::-webkit-progress-value]:bg-copper"
                            value={subscription.leads_used} max={subscription.leads_limit || 1} />
                        <p className="text-xs text-ash tabular-nums">{subscription.leads_used} из {subscription.leads_limit} лидов</p>
                    </>}
                </Link>}
                <Menu as="div" className="relative border-t pt-4">
                    <MenuButton className="flex w-full items-center gap-3 rounded-lg p-2 text-sm hover:bg-raised" aria-label="Меню пользователя">
                        <Initials name={user.name} /><span className="truncate">{user.name}</span><ChevronsUpDown className="ml-auto size-4 shrink-0 text-ash" />
                    </MenuButton>
                    <MenuItems className="absolute inset-x-0 bottom-full z-10 rounded-xl border bg-raised p-1 text-sm shadow-lg">
                        <MenuItem><Link href={route('profile.edit')} className="flex gap-2 rounded-lg p-3 data-focus:bg-line"><Settings2 className="size-4" />Профиль и компания</Link></MenuItem>
                        <MenuItem><Link href={route('logout')} method="post" as="button" className="flex w-full gap-2 rounded-lg p-3 data-focus:bg-line"><LogOut className="size-4" />Выйти</Link></MenuItem>
                    </MenuItems>
                </Menu>
            </div>
        </div>
    );
}

export default function Authenticated({ header, children, showFlash = true }: PropsWithChildren<{ header?: ReactNode; showFlash?: boolean }>) {
    const { flash } = usePage().props;
    return (
        <div className="signal min-h-dvh bg-graphite text-[#f6f4ee] selection:bg-copper/30 lg:pl-64">
            <a href="#main" className="sr-only focus:not-sr-only">Перейти к содержимому</a>
            <aside className="fixed inset-y-0 left-0 hidden w-64 overflow-y-auto border-r bg-panel lg:block"><Sidebar /></aside>
            <div className="sticky top-0 z-30 flex h-16 items-center justify-between border-b bg-panel px-4 lg:hidden">
                <Link href="/" aria-label="LeadGuard AI — главная" className="min-w-0"><ApplicationLogo variant="dark" className="w-36 max-w-full" /></Link>
                <Sheet>
                    <SheetTrigger render={<Button variant="ghost" className="h-10 gap-2" />}><MenuIcon />Меню</SheetTrigger>
                    <SheetContent side="left" className="signal gap-0 overflow-y-auto bg-panel data-[side=left]:w-[min(90vw,20rem)]">
                        <SheetTitle className="sr-only">Меню кабинета</SheetTitle>
                        <Sidebar />
                    </SheetContent>
                </Sheet>
            </div>
            {header && <header className="border-b bg-panel"><div className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">{header}</div></header>}
            <main id="main">
                {showFlash && (flash.success || flash.error) && <div className="mx-auto max-w-7xl space-y-2 px-4 pt-5 sm:px-6 lg:px-8">
                    {flash.success && <p role="status" className="rounded-lg bg-emerald-500/10 p-4 text-sm text-emerald-200">{flash.success}</p>}
                    {flash.error && <p role="alert" className="rounded-lg bg-red-500/10 p-4 text-sm text-red-200">{flash.error}</p>}
                </div>}
                {children}
            </main>
        </div>
    );
}
