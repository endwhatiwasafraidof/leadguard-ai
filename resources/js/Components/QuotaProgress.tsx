export function QuotaProgress({ used, limit }: { used: number; limit: number }) {
    return <progress aria-label="Использование квоты" value={Math.min(used, limit)} max={Math.max(1, limit)} className="h-2 w-full overflow-hidden rounded-full border-0 bg-zinc-200 accent-emerald-600 [&::-webkit-progress-bar]:rounded-full [&::-webkit-progress-bar]:bg-zinc-200 [&::-webkit-progress-value]:rounded-full [&::-webkit-progress-value]:bg-emerald-600 [&::-moz-progress-bar]:rounded-full [&::-moz-progress-bar]:bg-emerald-600" />;
}
