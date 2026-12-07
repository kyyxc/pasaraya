import { Link } from '@inertiajs/react';
import { Menu, PanelLeftClose, PanelLeftOpen, X } from 'lucide-react';
import { useState } from 'react';

function NavigationGroups({ groups, collapsed = false, onNavigate = () => {}, currentPath }) {
    const isActive = (href) => currentPath === href || currentPath.startsWith(`${href}/`);

    return (
        <nav className="space-y-6 text-sm" aria-label="Navigasi utama">
            {groups.map((group) => (
                <div key={group.label}>
                    {!collapsed ? <p className="px-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-muted-foreground">{group.label}</p> : null}
                    <div className="mt-3 space-y-1">
                        {group.items.map((item) => {
                            const Icon = item.icon;
                            const active = isActive(item.href);

                            return (
                                <Link
                                    key={`${group.label}-${item.label}`}
                                    href={item.href}
                                    onClick={onNavigate}
                                    title={collapsed ? item.label : undefined}
                                    aria-current={active ? 'page' : undefined}
                                    className={[
                                        'flex items-center rounded-xl transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                        collapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-3 py-2',
                                        active ? 'bg-primary/10 font-medium text-primary' : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                    ].join(' ')}
                                >
                                    <Icon className="size-4 shrink-0" />
                                    {!collapsed ? <span>{item.label}</span> : null}
                                </Link>
                            );
                        })}
                    </div>
                </div>
            ))}
        </nav>
    );
}

export default function RoleSidebar({
    currentPath,
    title,
    roleLabel,
    groups,
    footerLabel,
    footerTitle,
    footerDescription,
    collapsedLabel,
}) {
    const [collapsed, setCollapsed] = useState(false);
    const [mobileOpen, setMobileOpen] = useState(false);

    return (
        <>
            <style>{`
                @media (min-width: 1024px) {
                    main:has(> aside[data-collapsed="true"]) > div { padding-left: 5rem !important; }
                    main:has(> aside[data-collapsed="false"]) > div { padding-left: 18rem !important; }
                }
            `}</style>

            <aside
                data-collapsed={collapsed}
                className={[
                    'fixed inset-y-0 left-0 z-30 hidden border-r border-border bg-card/95 backdrop-blur-sm lg:flex lg:flex-col',
                    collapsed ? 'w-20 px-3 py-4' : 'w-72 px-5 py-6',
                ].join(' ')}
            >
                <div className="flex items-center justify-between gap-3 px-2">
                    <div className={['flex items-center gap-3', collapsed ? 'w-full justify-center' : ''].join(' ')}>
                        {!collapsed ? (
                            <>
                                <img src="/images/logo.png" alt="Pasaraya" className="size-10 rounded-2xl border border-border bg-background object-contain p-1.5" />
                                <div>
                                    <p className="text-[10px] font-semibold uppercase tracking-[0.2em] text-primary">Pasaraya</p>
                                    <p className="text-sm font-medium text-foreground">{roleLabel}</p>
                                </div>
                            </>
                        ) : (
                            <img src="/images/logo.png" alt="Pasaraya" className="size-9 rounded-xl border border-border bg-background object-contain p-1.5" />
                        )}
                    </div>
                    <button
                        type="button"
                        onClick={() => setCollapsed((value) => !value)}
                        className="inline-flex size-8 items-center justify-center rounded-lg border border-border bg-background text-muted-foreground transition hover:text-foreground"
                        aria-label={collapsed ? 'Perluas sidebar' : 'Ciutkan sidebar'}
                    >
                        {collapsed ? <PanelLeftOpen className="size-4" /> : <PanelLeftClose className="size-4" />}
                    </button>
                </div>

                <div className="mt-8 min-h-0 flex-1 overflow-y-auto">
                    <NavigationGroups groups={groups} collapsed={collapsed} currentPath={currentPath} />
                </div>

                <div className={['mt-5 rounded-[24px] border border-border bg-background p-4', collapsed ? 'px-2 py-3' : ''].join(' ')}>
                    {!collapsed ? (
                        <>
                            <p className="text-xs uppercase tracking-[0.15em] text-muted-foreground">{footerLabel}</p>
                            <p className="mt-2 truncate text-lg font-semibold text-foreground">{footerTitle}</p>
                            <p className="mt-1 text-sm text-muted-foreground">{footerDescription}</p>
                        </>
                    ) : <p className="text-center text-[10px] font-semibold uppercase tracking-[0.18em] text-primary">{collapsedLabel}</p>}
                </div>
            </aside>

            <button
                type="button"
                onClick={() => setMobileOpen(true)}
                className="fixed bottom-4 left-4 z-40 inline-flex items-center gap-2 rounded-full border border-border bg-card px-4 py-2.5 text-sm font-medium text-foreground shadow-lg lg:hidden"
                aria-label={`Buka navigasi ${title}`}
                aria-expanded={mobileOpen}
            >
                <Menu className="size-4" />
                Menu
            </button>

            {mobileOpen ? (
                <div className="fixed inset-0 z-50 bg-slate-950/50 lg:hidden" onClick={() => setMobileOpen(false)}>
                    <aside
                        className="flex h-full w-[min(20rem,88vw)] flex-col overflow-y-auto border-r border-border bg-card p-5 shadow-xl"
                        onClick={(event) => event.stopPropagation()}
                        aria-label={`Navigasi ${title}`}
                    >
                        <div className="mb-6 flex items-center justify-between gap-3">
                            <div className="flex items-center gap-3">
                                <img src="/images/logo.png" alt="Pasaraya" className="size-10 rounded-xl border border-border bg-background object-contain p-1.5" />
                                <div>
                                    <p className="text-[10px] font-semibold uppercase tracking-[0.2em] text-primary">Pasaraya</p>
                                    <p className="text-sm font-medium text-foreground">{roleLabel}</p>
                                </div>
                            </div>
                            <button type="button" onClick={() => setMobileOpen(false)} className="inline-flex size-9 items-center justify-center rounded-lg border border-border text-muted-foreground" aria-label="Tutup navigasi">
                                <X className="size-4" />
                            </button>
                        </div>
                        <NavigationGroups groups={groups} currentPath={currentPath} onNavigate={() => setMobileOpen(false)} />
                    </aside>
                </div>
            ) : null}
        </>
    );
}
