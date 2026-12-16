// Laravel returns translated strings in the Inertia props, not validation rule names.
const messages = new Map([
    ['These credentials do not match our records.', 'Неверная почта или пароль.'],
    ['The provided password is incorrect.', 'Неверный пароль.'],
    ['The password is incorrect.', 'Неверный текущий пароль.'],
    ['Your password has been reset.', 'Пароль изменён. Войдите с новым паролем.'],
    ['We have emailed your password reset link.', 'Запрос принят. Проверьте почту и папку «Спам».'],
    ['Please wait before retrying.', 'Подождите немного перед повторным запросом.'],
    ['This password reset token is invalid.', 'Ссылка для сброса пароля недействительна. Запросите новую.'],
    ["We can't find a user with that email address.", 'Аккаунт с таким адресом не найден.'],
    ['The email field must be a valid email address.', 'Укажите корректный адрес электронной почты.'],
    ['The email field must be lowercase.', 'Введите адрес электронной почты строчными буквами.'],
    ['The email has already been taken.', 'Этот адрес уже используется.'],
    ['The password field confirmation does not match.', 'Пароли не совпадают.'],
    ['The token field is required.', 'В ссылке нет кода сброса пароля. Запросите новую ссылку.'],
]);

export function authMessage(message: string): string {
    const known = messages.get(message);
    if (known) return known;

    const throttle = message.match(/^Too many login attempts\. Please try again in (\d+) seconds\.$/);
    if (throttle) return `Слишком много попыток входа. Повторите через ${throttle[1]} сек.`;

    const length = message.match(/^The .+ field must (be at least|not be greater than) (\d+) characters\.$/);
    if (length) return `Количество символов — ${length[1] === 'be at least' ? 'не менее' : 'не более'} ${length[2]}.`;

    if (/^The .+ field is required\.$/.test(message)) return 'Заполните это поле.';
    if (/^The .+ field must be a string\.$/.test(message)) return 'Введите текст.';
    return message;
}
