import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';

export default function PageBreadcrumbs({ items = [] }) {
    return (
        <nav aria-label="Breadcrumb" className="text-sm">
            <ol className="flex flex-wrap items-center gap-2 text-muted-foreground">
                {items.map((item, index) => {
                    const current = index === items.length - 1;

                    return (
                        <li key={`${item.label}-${index}`} className="inline-flex min-w-0 items-center gap-2">
                            {index > 0 ? <ChevronRight className="size-3.5 shrink-0" aria-hidden="true" /> : null}
                            {current || !item.href ? (
                                <span aria-current={current ? 'page' : undefined} className={current ? 'truncate font-medium text-foreground' : 'truncate'}>{item.label}</span>
                            ) : (
                                <Link href={item.href} className="truncate transition-colors hover:text-primary">{item.label}</Link>
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}
