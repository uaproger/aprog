# Довідник API

Цей довідник описує реалізацію в репозиторії. Глобальні функції завантажуються через Composer за умови, що функція з таким ім'ям ще не існує. Маніфест вимагає PHP 8.1+ і `ext-ctype`. Для API, що використовують Laravel, потрібен відповідний застосунок і його залежності. Таймер потребує також `phpunit/php-timer`, який встановлюється окремо в застосунку. Див. [composer.json](../composer.json), [хелпери](../src/Helpers/).

## Дані та форматування

| Функція | Поведінка |
| --- | --- |
| `arr($array, $key, $default = null)` | Один ключ масиву або властивість об'єкта через `??`. Відсутнє або `null` дає `$default`. Для інших типів повертає `null`, навіть якщо задано `$default`. |
| `object(array $data = []): stdClass` | Рекурсивно перетворює асоціативні масиви на об'єкти. Порожні масиви залишаються масивами, масив із індексом `0` обробляється як список. |
| `zerosArticle(string\|int\|null $number = null, int $countChars = 5): string` | Обрізає пробіли й доповнює зліва нулями до заданої ширини. |
| `bold($text): string` | Обгортає текст у `<b>` без екранування. Не вставляйте недовірений текст у HTML без окремого екранування. |
| `sanitize_quotes(?string $value): ?string` | Видаляє перелічені в коді ASCII та типографські лапки й апострофи. `null` залишається `null`. |
| `parseCustomMarkup(string $text): string` | Екранує HTML, потім розмічає блоки та фрагменти коду, `**жирний**` і рядки `* пункт`. Повертає HTML у `div`. Це обмежений формат, не повний Markdown. |
| `guid(mixed $data = null): string` | Без аргументу використовує випадкові байти. З аргументом нормалізує його та хешує SHA-256. В обох випадках виставляє біти версії 5 і варіанта RFC 4122. Це власна схема, не стандартний namespace-based UUID v5. |
| `normalizeGuidData(mixed $data): string` | Рекурсивно сортує ключі масивів, перетворює об'єкти на масиви та серіалізує дані для `guid()`. |
| `parse_ipn(string $ipn): array` | Перевіряє лише наявність десяти цифр, обчислює дату та стать за цифрами. Не перевіряє контрольну суму. Повертає і вхідний ІПН. Передавайте персональні дані в журнали лише за окремою потребою. |
| `isPhone(?string $number = null): bool` | Лише цифри. Префікс із `phone.codes` і рівно дев'ять цифр після нього. Запасний префікс — `380`. Потребує Laravel `config()`. |
| `code_location(): string` | Повертає файл і рядок кадру виклику або `unknown:0`. Результат може розкривати шляхи сервера. |

Див. [Helper.php](../src/Helpers/Helper.php).

## PRG1

- `prg($json)->enc()` перетворює JSON у PRG1. Приведіть результат до рядка або викличте `->file($path)`, щоб записати й повернути текст PRG1. Запис додає суфікс `.prg`, якщо його бракує. Регістр наявного розширення зберігається.
- `prg($text)->dec()` перетворює PRG1 на мінімізований JSON. `prg()->file($path)->dec()` спершу читає його з диска.
- Приведіть результат `dec()` до рядка для отримання JSON або викличте `->toArray()` для кореневого об’єкта чи масиву.
- `Aprog\Prg::fromJson($json)` і `Aprog\Prg::toJson($prg)` перетворюють текст між форматами без округлення числових літералів. Помилки формату спричиняють `InvalidArgumentException`. Помилки файлових операцій спричиняють `RuntimeException`.

## Обгортка даних

`wrap(mixed $array = [], string|int|null $key = null, mixed $default = null): ArrWrapper` створює [ArrWrapper](../src/Services/ArrWrapper.php). З ключем одразу викликає `get`. Методи `get`, `map`, `filter`, `pluck`, `sort`, `slice`, `set` і `update` повертають нову обгортку, не змінюючи початкову.

```php
$data = wrap(['user' => ['name' => 'Олена']]);
$name = $data->val('user.name', 'Невідомо');
$updated = $data->set('user.city', 'Київ')->toArray();
$sum = wrap([1, 2, 3])->reduce(fn ($acc, $item) => $acc + $item, 0);
```

- `has(string|int $key): bool` перевіряє безпосередній ключ. Для масивів і Collection наявний `null` вважається наявним, для об'єктів використовується `isset`.
- `get(string|int $key, mixed $default = null): static` повертає обгортку значення. Ключ масиву зі значенням `null` зберігається, а Collection та об'єкт використовують поведінку `??`/`isset`.
- `path(string $path, mixed $default = null): mixed` і `pathValue(...)` проходять розділений крапками шлях. `null` на будь-якому кроці повертає резервне значення. `val(string|int|null $key = null, mixed $default = null): mixed` без ключа розгортає значення, з крапкою використовує шлях. `getValue(...)` читає один ключ.
- `isNull()` перевіряє точний `null`, `isEmpty()` використовує PHP `empty()`. `__get` делегує `get`, `__isset` — `has`, рядкове приведення повертає лише скалярне значення.
- `toArray()` повертає масив, перетворену Collection або JSON-перетворення об'єкта. Для скаляра — `[]`. `toObject()` повертає об'єкт як є, масив перетворює через JSON, скаляр — на порожній об'єкт. `toCollection()` потребує Laravel. `toJson(int $flags = 0)` кодує результат `toArray()`.
- `map(callable $callback)`, `filter(?callable $callback = null)`, `pluck(string $key)` та `sort(?callable $callback = null)` делегують Laravel Collection. `sort` переіндексовує результат. `slice(int $offset, ?int $length = null)` використовує `array_slice`. `reduce(callable $callback, mixed $initial = null)` викликає callback з накопичувачем, значенням і ключем.
- `set(string|int|null $key, mixed $value = null)` підтримує шлях через крапки. Якщо `$value === null`, додає сам `$key` у кінець. Цим викликом не можна встановити `null` як значення ключа. `update(string|array $keyOrArray, mixed $value = null)` делегує `set`, зокрема має це саме обмеження.
- `exists(string $keyOrPath)` для простого ключа перевіряє ненульове значення. Для шляху з крапками поточна реалізація викликає `isNull()` на результаті `path()`, який є сирим значенням, тому може завершитися помилкою. Використовуйте `path()` з власною перевіркою.

## Вхідні дані, файли та приватність

Див. [Helper.php](../src/Helpers/Helper.php).

- `ip(): ?string` послідовно читає заголовки з `$_SERVER`, включно з forwarded-заголовками, і повертає першу валідну IP. Ці заголовки можуть бути надані клієнтом. Функція не перевіряє довірені проксі.
- `uniqueBrowser(): string` хешує user agent, IP, cookie `uniqueBrowser` і сталу сіль. Якщо cookie немає, використовує `rand()`, але не встановлює cookie. Результат може змінюватися між викликами. Це не надійний ідентифікатор для авторизації.
- `route_logs()` повертає Laravel Collection з іменем, розміром і часом зміни файлів у `storage/logs`. `route_log_path(?string $filename): string` приймає лише наявний звичайний файл із допустимим ім'ям лог-файлу без роздільників і символічних посилань. Інакше викликає 404. `route_log(...)` повертає файл у відповіді, `route_remove_log(...)` видаляє його і повертає JSON. Авторизацію доступу до цих функцій має забезпечити застосунок.
- `file_put(string|array|object $content, ?string $file = null, bool $json = true, bool $base = true, bool $public = false): bool|int` записує файл через Laravel File. За `json=true` кодує дані та використовує ім'я `json/<ім'я>.json`. Без імені — поточний час. `base` має пріоритет над `public`. Інакше шлях передається як є. Функція не створює гарантовано цільовий каталог `json` і не перевіряє довіреність шляху.
- `file_get(string $file, bool $json = true)` повертає **рядок файлу**, а не декодований JSON. За замовчуванням читає `base_path('json/<ім'я>.json')`, інакше — переданий шлях.

## Винятки, переклади й накопичення

`mail_content_exception(Throwable $exception): string` включає повідомлення і повний стек. `mail_for_developer(string $name, string $header, string|Throwable $content, ?string $mail = null)` створює [MailForDeveloper](../src/Mails/MailForDeveloper.php), але сам не відправляє лист. `content_exception(?Throwable $exception = null): string` формує HTML із повідомлення та до трьох кадрів або накопичених помилок. Без аргументу повертає `code_location()`. Такі дані можуть містити приватний вміст і шляхи.

[AprogException](../src/Exceptions/AprogException.php) приймає `(?string $message = null, int $code = 0, ?Throwable $previous = null, array $params = [], bool $print = true)`. Для ненульового повідомлення перекладає його, додає переклади й trace до накопичувача. За `print=true` також пише лог. `exception(string $class, string $method, array $params = [], string $type = 'static'): AprogException` делегує [SetAprog](../src/Exceptions/SetAprog.php): викликає статичний метод або метод нового екземпляра (`instance`). Відсутній клас/метод або невідомий тип повертає `AprogException`. Очікується, що викликаний метод також поверне його.

`Aprog\Helpers\Lang::translations(string $key, array $params = []): array` перекладає ключ та рядкові параметри для локалей `accum.locales` і повертає масив, що містить один масив локаль → переклад. Див. [Lang.php](../src/Helpers/Lang.php).

[Aprog\Services\AccumulatedErrorsService](../src/Services/AccumulatedErrorsService.php) отримується через `init()` із контейнера Laravel. Провайдер реєструє singleton. `add(string|array $message, ?string $context = null, string|int|null $key = null)` додає повідомлення з необов'язковим контекстом, пропускаючи знайдені дублікати. `all()`, `has()`, `remove($value): bool`, `clear()` керують повідомленнями. `remove` шукає лише верхній рівень і логує відсутнє значення. `addTrace(Throwable $exception)` / `getTrace()` зберігають файл і рядок. `addError(Throwable $exception)` додає повідомлення і місце до окремого списку та за відсутності повідомлень додає перекладене звернення до підтримки. `allErrors()` і `clearErrors()` керують цим списком. `clear()` не очищує його або trace.

## Таймер і журнали

[Timer.php](../src/Helpers/Timer.php): `timeStart(): SebastianBergmann\Timer\Timer` запускає таймер, `timeStop(Timer $timer): string` зупиняє його. `checkMemory(?int $start = null, ?string $label = null, bool $usage = false, bool $peak = true): int|array` без початкового значення повертає байти. Інакше — різницю `used_mb`, абсолютний `peak_mb`, `limit_mb` та необов'язковий `label`. `limit_mb` отримується простим видаленням `M`, тож інші формати ліміту не нормалізуються. `tm()` без аргументів повертає обгортку з `timer` і `memory`. Із самим таймером — рядок часу, із самим стартом пам'яті — масив, з обома — обгортку результатів.

```php
$start = tm();
// Робота застосунку.
$result = tm($start->val('timer'), $start->val('memory'));
$elapsed = $result->val('timer');
```

[Logger.php](../src/Helpers/Logger.php): `blockLogError($url, $message = 'err-except')` і `blockInfo(...)` записують блоки через Laravel Log. З одним аргументом він стає повідомленням, а місце визначається автоматично. Масиви й об'єкти пишуться у зворотному порядку як JSON. `blockExceptionError(Throwable $exception)` логує файл, рядок і повідомлення. `debugException(Throwable $throwable, ?string $key = null, bool $clearInstance = false, int $length = 10)` додає до десяти кадрів за замовчуванням і виводить помилки через `bugger`. `0` пропускає кадри.

`bugger(?string $key = null, mixed $log = null, string $channel = 'default'): LogAccumulator` отримує іменований статичний екземпляр [LogAccumulator](../src/Accumulators/LogAccumulator.php), додаючи запис лише коли обидва аргументи не `null`. `add($key, $log = null, $throwable = false)` накопичує звичайний запис, `addError($key = 'Error', $error = null)` — помилку. `null` замінюється на `#####`. `print()` пише звичайні записи й помилки та скидає стан. `echo($resetInstance = false, $trace = null)` пише лише помилки й очищує їх. `reset()` очищує все, `resetError($resetInstance = false)` — помилки. Алфавіт і довжина індексу беруться з `app.log.alphabet` та `app.log.length`. Не передавайте секрети чи персональні дані у журнали.

## Інтеграційні сервіси

[Aprog\Services\Gemini](../src/Services/Gemini.php): `new Gemini(string $userId)` потребує непорожнього `gemini.key`. `ask(string $message): string` надсилає повідомлення разом з історією HTTP POST на `gemini.url`. Успішну відповідь та запит зберігає в Laravel Cache під ключем `gemini_chat_history_<userId>` назавжди або на `gemini.life.duration` хвилин. Невдала або порожня відповідь дає `[No response]` без запису історії. Мережевий виняток може поширитися. `getHistory(): array` читає кеш, `reset(): void` видаляє історію. `gemini(string $content, string $userID = '001')` створює сервіс і викликає `ask`. Не надсилайте конфіденційні дані без відповідного дозволу. Ключ включається в URL запиту.

[Aprog\Services\Telegram](../src/Services/Telegram.php): `telegram(?string $token = null)` створює екземпляр, який використовує переданий токен або `telegram.token`. `message(string $text, int|string|null $chatId = null, ?string $parseMode = null, bool $disableWebPagePreview = false): array` надсилає `sendMessage` з таймаутом 10 секунд і повертає JSON-масив успішної відповіді. ID за замовчуванням береться з `telegram.user_id`. Режим, якого немає у `telegram.mods`, скасовується з логом. Помилки надсилання обгортаються в `AprogException`. Автоматичного повтору немає. Текст передається зовнішньому сервісу.

## Коди помилок

[Aprog\Models\ErrorCode](../src/Models/ErrorCode.php) — Eloquent-модель із рядковим первинним ключем `code`, полем `description` і часовими мітками. `get(string $code, string $default = 'Невідома помилка'): string` читає опис. `add(string $code, string $description): string` виконує `updateOrCreate` і в `finally` очищує статичний кеш. `all($columns = ['*']): array` повертає `code => description` та фактично ігнорує `$columns`. `clear(): void` очищує кеш. Кеш локальний для PHP-процесу. Зміни з інших процесів не інвалідують його. У транзакції `all()` читає БД напряму і не заповнює кеш. Порожній кеш завантажується повторно. Схему описано в [міграції](../src/database/migrations/2025_07_16_000000_create_error_codes_table.php).

## Генератори та Laravel

[Провайдер](../src/AprogServiceProvider.php) реєструє команди, singleton накопичувача, об'єднує `accum`, `gemini`, `telegram`, `aprog`, завантажує міграції, маршрути й views. `phone` доступний для публікації, але не об'єднується провайдером. `isPhone()` має власний запасний код. Теги публікації: `config`, `views`, `aprog-favicon`, `aprog-fonts`. Маршрути консолі захищено `web`, налаштованим middleware і [AuthorizeConsole](../src/Http/Middleware/AuthorizeConsole.php). Favicon має окремий маршрут. Деталі запуску й конфігурації — у [README](../README.md).

| Команда Artisan | Результат |
| --- | --- |
| `make:service {name?}` | Сервіс із `init()` та прикладом методу. Типове ім'я `Example`. |
| `make:property {name?}` | Клас властивостей і, за потреби, локальний базовий `Kernel`. Типове ім'я `Example`. |
| `make:enum {name=ExampleEnum} {--i}` | Порожній backed enum типу `string`. `--i` обирає `int`. |
| `make:accumulator {name=Example} {--l}` | Статичний акумулятор. `--l` генерує варіант із контейнером Laravel, який застосунок має зареєструвати. |

Генератори створюють каталоги й файли відносно поточного каталогу, не перезаписують наявний цільовий клас і мають затримку. Простори імен беруться з `Aprog\Logger::$config`. Див. [Logger](../src/Logger.php), [Service](../src/Service.php), [Property](../src/Property.php), [Enum](../src/Enum.php), [Accumulator](../src/Accumulator.php) та [AccumulatorLaravel](../src/AccumulatorLaravel.php). Згенерований `Kernel` відрізняється від пакетного [Properties\Kernel](../src/Properties/Kernel.php), який перехоплює помилки присвоєння й обгортає їх у `AprogException`.
