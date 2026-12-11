import { ApplicationLogo } from '@/Components/ApplicationLogo';
import { Link } from '@inertiajs/react';
import { PropsWithChildren } from 'react';

export default function Guest({ children }: PropsWithChildren) {
    return (
        <div className="flex min-h-screen flex-col items-center bg-zinc-950 pt-6 sm:justify-center sm:pt-0">
            <div>
                <Link href="/">
                    <ApplicationLogo variant="dark" className="h-12 w-64 text-zinc-100" />
                </Link>
            </div>

            <div className="mt-6 w-full overflow-hidden bg-zinc-900/70 px-6 py-8 border border-zinc-800 shadow-xl sm:max-w-md sm:rounded-lg">
                {children}
            </div>
        </div>
    );
}
