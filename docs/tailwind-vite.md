# Tailwind 4 и shadcn

Vite 8 запускает один компилятор `@tailwindcss/vite`. Его версия совпадает с
`tailwindcss` (4.3.5). Импорты и префиксы обрабатывает Tailwind. Подключать
старый PostCSS-плагин повторно не нужно.

Входная точка `resources/js/app.tsx` импортирует `resources/css/app.css`.
В CSS заданы пути сканирования JS, Blade и представлений пагинации Laravel,
плагин форм, шрифты, радиусы и цвета. Переменные темы уже содержат готовые
цвета. Вариант `dark:` активируется классом `.dark` на корневом элементе.
В `components.json` путь к JS-конфигурации Tailwind оставлен пустым.

## Проверка production-сборки из корня проекта в PowerShell

```powershell
node_modules\.bin\tsc.cmd --noEmit
npm.cmd run build
$manifest = Get-Content -Raw public/build/manifest.json | ConvertFrom-Json
$file = $manifest.'resources/js/app.tsx'.css[0]
$css = (Get-Content -Raw "public/build/$file").Replace('\', '')
if ($css -match '@(theme|utility|custom-variant|source|plugin|tailwind)\b') {
    throw 'В CSS остались директивы Tailwind'
}
foreach ($marker in @('data-open:animate-in', 'data-closed:animate-out',
    'data-[side=right]:data-starting-style:translate-x-', 'data-ending-style:opacity-0',
    'shadow-xs', 'dark:bg-input/30', 'var(--popover)', '@keyframes enter')) {
    if (-not $css.Contains($marker)) { throw "Отсутствует $marker" }
}
```

Для проверки в браузере убедитесь, что Laravel отдаёт именно этот файл из
`/build/assets/` и не подключает `@vite/client`. При активном `public/hot`
обычный локальный запуск Laravel использует сервер разработки.

В дашборде откройте симулятор, список статусов и переписку. У Base UI Dialog
появляется `data-open`, у Sheet за переход отвечают `data-starting-style`
и `data-ending-style`. Select при `data-align-trigger="true"` отключает анимацию
для выравнивания по выбранному пункту. Escape должен закрывать всплывающий
элемент и возвращать фокус. Скриншоты этой проверки сохранены локально
и исключены из текущего состава Git. Актуальные виды кабинета представлены
в [подборке «Сигнал»](verification/signal/).

Источники — [переход на Tailwind 4](https://tailwindcss.com/docs/upgrade-guide),
[Vite](https://tailwindcss.com/docs/installation/using-vite),
[shadcn и Tailwind 4](https://ui.shadcn.com/docs/tailwind-v4).
