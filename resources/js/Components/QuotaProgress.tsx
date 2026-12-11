export function QuotaProgress({ used, limit }: { used: number; limit: number }) {
    return <progress aria-label="Использование квоты" value={Math.min(used, limit)} max={Math.max(1, limit)} className="h-2 w-full overflow-hidden rounded-full border-0 bg-zinc-800 accent-orange-500 [&::-webkit-progress-bar]:rounded-full [&::-webkit-progress-bar]:bg-zinc-800 [&::-webkit-progress-value]:rounded-full [&::-webkit-progress-value]:bg-orange-500 [&::-moz-progress-bar]:rounded-full [&::-moz-progress-bar]:bg-orange-500" />;
}
