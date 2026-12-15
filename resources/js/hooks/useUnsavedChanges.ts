import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import type { PendingVisit } from '@inertiajs/core';

// This project's TypeScript DOM library predates the browser Navigation API.
type Traversal = Event & {
    navigationType: string;
    destination: { sameDocument: boolean; key: string };
};

export function useUnsavedChanges(dirty: boolean, saving: boolean, close: () => void) {
    const [pending, setPending] = useState<{ resume?: () => void } | null>(null);
    // A visit may carry credentials. Permit it once without retaining its data.
    const [submissions] = useState(() => new WeakSet<PendingVisit>());
    const leaving = useRef(false);

    useEffect(() => {
        if (!dirty && !saving) {
            leaving.current = false;
            return;
        }

        const stop = router.on('before', event => {
            const { visit } = event.detail;
            if (leaving.current || visit.prefetch || submissions.delete(visit)) return;
            event.preventDefault();
            if (!saving) setPending({ resume: () => router.visit(visit.url, visit) });
        });

        function warn(event: BeforeUnloadEvent) {
            if (leaving.current) return;
            event.preventDefault();
            event.returnValue = true;
        }

        // Inertia 2's "before" does not cover Back/Forward. Cancel a supported
        // traversal before popstate, without modifying or replaying history entries.
        const navigation = (window as Window & {
            navigation?: EventTarget & { traverseTo: (key: string) => void };
        }).navigation;
        function traverse(event: Event) {
            const { navigationType, destination } = event as Traversal;
            if (leaving.current || navigationType !== 'traverse' || !event.cancelable || !destination.sameDocument) return;
            event.preventDefault();
            if (!saving) setPending({ resume: () => navigation?.traverseTo(destination.key) });
        }

        if (dirty) window.addEventListener('beforeunload', warn);
        navigation?.addEventListener('navigate', traverse);
        return () => {
            stop();
            window.removeEventListener('beforeunload', warn);
            navigation?.removeEventListener('navigate', traverse);
        };
    }, [dirty, saving, submissions]);

    return {
        allowSubmission: (visit: PendingVisit) => { submissions.add(visit); },
        requestClose: () => {
            if (saving || pending) return;
            if (dirty) setPending({});
            else close();
        },
        confirming: pending !== null,
        continueEditing: () => setPending(null),
        discard: () => {
            leaving.current = true;
            setPending(null);
            close();
            pending?.resume?.();
        },
    };
}
