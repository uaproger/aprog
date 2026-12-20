# aprog — утиліти для Laravel

`uaproger/aprog` — PHP-бібліотека для Laravel-застосунків. Вона додає генератори класів, обгортку для вкладених даних, накопичення помилок і логів, таймери, шаблон листа для розробника та опційні інтеграції з Telegram і Gemini. Вебконсоль призначена для операторів застосунку з окремим дозволом.

- [Встановлення](#встановлення)
- [Приклади використання](#приклади-використання)
- [Генератори Artisan](#генератори-artisan)
- [Налаштування](#налаштування)
- [Доступ до вебконсолі](#доступ-до-вебконсолі)
- [Ресурси й шаблон листа](#ресурси-й-шаблон-листа)
- [Перевірка змін](#перевірка-змін)
- [Повний довідник API](docs/reference.md)

## Встановлення

Потрібні PHP 8.1 або новіший, розширення `ctype`, Composer і Laravel-застосунок для можливостей, які залежать від Laravel. Маніфест фіксує мінімальний PHP і розширення. Для розвідки сумісності звіряйте також вимоги вашого Laravel-застосунку та перевіряйте його lockfile.

У корені застосунку:

```sh
composer require uaproger/aprog
php artisan package:discover
```

Laravel підключає `Aprog\AprogServiceProvider` через Composer autodiscovery. Провайдер реєструє команди Artisan, маршрути, міграцію, конфігурацію та простір імен Blade `aprog::`. Composer автозавантажує класи з простору імен `Aprog\` та глобальні хелпери.

Для каталогу кодів помилок застосуйте міграції у своєму звичайному циклі розгортання. Для першої перевірки використайте окрему тестову БД:

```sh
php artisan migrate
php artisan migrate:status
```

Міграція пакета створює таблицю `error_codes` і викликає сідер початкових кодів. Базові хелпери форматування, обгортка даних і таймери окремої міграції не потребують.

Пакет доступний на [Packagist](https://packagist.org/packages/uaproger/aprog). У застосунку фіксуйте версію через `composer.lock`.

## Приклади використання

### Вкладені дані

```php
$data = [
    'order' => ['number' => 42, 'customer' => ['name' => 'Олена']],
];

$customerName = wrap($data)->path('order.customer.name', 'Невідомий клієнт');
$orderNumber = wrap($data)->get('order')->val('number');
$article = zerosArticle($orderNumber, 5);
```

`wrap()` повертає `ArrWrapper`. Метод `get()` повертає нову обгортку, а `path()` та `val()` повертають значення. Використовуйте `path()` для шляху з крапками, а `arr()` для читання одного ключа без обгортки. У довіднику описано різницю між відсутнім ключем і значенням `null`.

### Формати PRG1 та PRG2

Хелпер `prg()` перетворює текст JSON у PRG і назад. Він доступний через Composer і працює без Laravel.

```php
$prg = prg('{"project":{"name":"My format"}}')->enc();
$json = (string) prg($prg)->dec();
$arr = prg($prg)->dec()->toArray();
$prgText = prg($json)->enc()->file('path/project');
$jsonFromFile = (string) prg()->file('path/project.prg')->dec();
$arrFromFile = prg()->file('path/project.prg')->dec()->toArray();
prg($json)->enc(2)->file('path/project-v2');
```

`enc()` повертає об’єкт, який можна привести до рядка PRG1 або передати у `prg($prg)->dec()`. Метод `file($path)` дописує розширення `.prg`, якщо його бракує, і повертає записаний текст. Наявне розширення зберігається також у верхньому регістрі. Для запису потрібен наявний каталог. Помилка запису спричиняє `RuntimeException`.

`prg()->file($path)` читає наявний файл як вхідні дані для `dec()`. Помилка читання спричиняє `RuntimeException`.

Результат `dec()` можна привести до мінімізованого JSON-рядка зі збереженням запису чисел. `toArray()` повертає PHP-масив для кореневого об’єкта або масиву. Цілі числа за межами діапазону PHP зберігаються як рядки. Для кореневого скаляра `toArray()` спричиняє `UnexpectedValueException`.

Для прямого перетворення тексту також доступні `Aprog\Prg::fromJson()` і `Aprog\Prg::toJson()`. Некоректний синтаксис, невідомі коди словника й повторювані ключі спричиняють `InvalidArgumentException`.

Перевірки конвертера запускаються командою `php tests/prg.php`.

`enc(2)` і `Aprog\Prg::fromJson($json, 2)` створюють PRG2 зі словником і таблицями однотипних об’єктів. Без номера версії кодер створює PRG1. Декодер визначає версію за заголовком. [Специфікація PRG2](docs/prg2.md) · [Довідник API](docs/reference.md).

### Таймер і логування

Для `timeStart()`, `timeStop()` і `tm()` з таймером потрібен `phpunit/php-timer` у застосунку. Aprog сам пакета не встановлює. Перевірте наявність командою `composer show phpunit/php-timer`. Якщо використовуєте таймер поза тестами, відповідна залежність має бути доступна й без dev-пакетів. Для `bugger()` і `checkMemory()` таймер не потрібен.

```php
$timer = timeStart();

$log = bugger('stage', 'Перевірка даних', channel: 'import');
$log->add('elapsed', timeStop($timer));
$log->print();
```

`timeStop()` повертає рядок із `Duration::asString()`. Формат визначає встановлена версія таймера. `bugger()` накопичує записи за назвою групи, `print()` виводить їх через Laravel Log і очищає накопичувач. Назва групи накопичувача не задає канал Laravel Log. `debugException($exception)` додає повідомлення й частину трасування. Перед логуванням прибирайте з контексту секрети та персональні дані.

### Коди помилок

```php
use Aprog\Models\ErrorCode;

ErrorCode::add('IMPORT_EMPTY', 'Файл імпорту порожній');
$description = ErrorCode::get('IMPORT_EMPTY', 'Невідома помилка');
```

`add()` створює або оновлює запис у БД. `get()` читає опис з кешу моделі й повертає передане резервне повідомлення для відсутнього коду. Після зовнішнього запису в таблицю, наприклад через іншу модель, викличте `ErrorCode::clear()` у процесі, де потрібно перечитати дані.

## Генератори Artisan

Запускайте генератори з кореня Laravel-застосунку. Назву класу підставляйте відповідно до його призначення.

| Команда | Результат за типовими шляхами |
| --- | --- |
| `php artisan make:property ImportOptions` | Клас у `app/Properties/Items` і базовий `app/Properties/Kernel.php`, якщо його ще немає. |
| `php artisan make:service ImportService` | Клас у `app/Services` зі статичним методом `init()`. |
| `php artisan make:accumulator ImportResult` | Клас зі статичним екземпляром у `app/Accumulators`. |
| `php artisan make:accumulator ImportScope --l` | Клас у `app/Accumulators`, який отримує екземпляр через контейнер Laravel. Для спільного екземпляра зареєструйте його вручну як singleton. |
| `php artisan make:enum ImportStatus` | Рядковий enum у `app/Enums`. |
| `php artisan make:enum ImportCode --i` | Цілочисельний enum у `app/Enums`. |

Після генерації перегляньте зміни через `git diff` і заповніть шаблони логікою застосунку. Пакет реєструє власну команду `make:enum`, тому в Laravel із вбудованою однойменною командою звіряйте фактичні опції через `php artisan help make:enum`.

## Налаштування

Базові налаштування провайдер підключає автоматично. Опублікуйте файли, якщо потрібно змінити параметри в застосунку:

```sh
php artisan vendor:publish --provider='Aprog\AprogServiceProvider' --tag=config
```

| Файл або ключ | Що налаштовує |
| --- | --- |
| `config/aprog.php` | `console.ability` — назва Laravel Gate, `console.middleware` — додаткові middleware застосунку. |
| `config/accum.php` | `locales` — локалі для `Aprog\Helpers\Lang::translations()`. Типово `uk` і `en`. |
| `config/phone.php` | `codes` для `isPhone()`. Без опублікованої конфігурації хелпер використовує код `380`. |
| `config/gemini.php` | Ключ, endpoint і політика зберігання історії Gemini. |
| `config/telegram.php` | Токен бота, типовий ID чату й дозволені режими розмітки. |
| `config/app.php` застосунку | Опційні `log.alphabet` і `log.length` для ідентифікаторів записів `LogAccumulator`. |

Наявні локальні зміни в конфігурації звіряйте з файлами пакета перед використанням `vendor:publish --force`.

### Telegram

| Змінна | Призначення |
| --- | --- |
| `TELEGRAM_BOT_TOKEN` | Токен бота. Потрібен для інтеграції, якщо не передаєте токен явно в `telegram()`. |
| `TELEGRAM_USER_ID` | Типовий ID чату. Можна замінити аргументом `chatId` конкретного виклику. |

```php
$response = telegram()->message('Імпорт завершено');
```

Успішний виклик повертає декодовану відповідь API з `ok: true`. Помилка відправлення передається як `AprogException`. Метод не повторює відправлення автоматично після неоднозначного мережевого збою. Для локальних тестів використовуйте `Http::fake()` і синтетичні дані.

### Gemini

| Змінна | Призначення |
| --- | --- |
| `GEMINI_KEY` | Ключ API, потрібний для інтеграції. |
| `GEMINI_URL` | Опційний endpoint із заповнювачем `{key}`. |
| `GEMINI_LIFE_DURATION` | Час зберігання історії в хвилинах. Використовується, коли `gemini.life.forever` вимкнено. |

```php
use Aprog\Services\Gemini;

$userId = 'demo-user-42';
$chat = new Gemini($userId);
$response = $chat->ask('Поясни цей приклад PHP українською');
```

Історія зберігається через Laravel Cache за переданим ідентифікатором. Для окремих розмов використовуйте окремі стабільні ідентифікатори. У типовій конфігурації історія зберігається без обмеження строку. Метод `reset()` очищає історію цього ідентифікатора. Відповідь HTTP з помилкою або відсутнім текстом повертає `[No response]` без додавання невдалої взаємодії в кеш. Відсутній ключ спричиняє помилку конфігурації. Політику кешування задавайте відповідно до того, які дані користувачі можуть надсилати в чат.

Значення ключів і токенів задавайте в приватному оточенні або сховищі секретів.

## Доступ до вебконсолі

| Маршрут | Призначення |
| --- | --- |
| `GET /aprog/console` | Сторінка вебконсолі. |
| `POST /aprog/console/run` | Виконання дозволеної команди. Застосовуються вебсесія, CSRF і та сама перевірка доступу. |
| `GET /aprog/favicon.png` | Публічний favicon пакета. |

Обидва маршрути консолі вимагають автентифікованого користувача й дозволу Laravel Gate. Без дозволу вони повертають `403`. Типова ability — `viewAprogConsole`. Реєструйте її в застосунку й надавайте лише операторам із правом виконувати команди.

Наприклад, якщо в застосунку вже визначено окреме право `operateInfrastructure`, додайте в `AppServiceProvider::boot()`:

```php
use App\Models\User;
use Illuminate\Support\Facades\Gate;

Gate::define(
    'viewAprogConsole',
    static fn (User $user): bool => $user->can('operateInfrastructure'),
);
```

Замість `operateInfrastructure` використайте чинне право свого застосунку. Власну назву Gate вкажіть у `aprog.console.ability`. Для вибору guard або додаткової політики використайте `aprog.console.middleware`. Із чинною конфігурацією `can:viewAprogConsole` додатково перейменовувати ability не потрібно. Після змін конфігурації перевірте кеш маршрутів і конфігурації за процедурою розгортання свого застосунку.

У браузері введіть `help`. Консоль підтримує діагностику `about`, `routes`, `php -v` і обмежений набір Artisan та Composer. Для команд Laravel і Composer на сервері мають бути відповідні CLI-програми. Composer запускається з кореня застосунку з `--no-scripts` і `--no-plugins`. Операції на кшталт міграцій виконуються зі справжньою конфігурацією застосунку. Перед дозволом доступу перевірте конфігурацію БД і права оператора. Для повного доступу до Artisan використовуйте CLI проєкту.

## Ресурси й шаблон листа

| Що опублікувати | Тег | Результат |
| --- | --- | --- |
| Конфігурація | `config` | Файли пакета в `config/`. |
| Лист розробнику | `views` | `resources/views/emails/for_developer.blade.php`. |
| Favicon | `aprog-favicon` | `public/favicon.png`. |
| Шрифти | `aprog-fonts` | `public/vendor/aprog/fonts/aprog/` із CSS і файлами шрифту. |

Для редагування шаблона листа опублікуйте `views`. Сам `MailForDeveloper` використовує `emails.for_developer` застосунку. Налаштуйте Laravel Mail і адресу `mail.developer` або передайте адресу в `mail_for_developer()`. Хелпер повертає Mailable, який потім можна передати в `Mail::send()`.

```sh
php artisan vendor:publish --provider='Aprog\AprogServiceProvider' --tag=views
php artisan vendor:publish --tag=aprog-favicon
php artisan vendor:publish --tag=aprog-fonts
```

Приклад для Blade:

```blade
<link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
<link rel="stylesheet" href="{{ asset('vendor/aprog/fonts/aprog/aprog.css') }}">
```

CSS реєструє сімейство `Aprog` із вагами 300, 400 і 500. Без публікації favicon можна отримати через іменований маршрут `aprog.favicon`.

## Перевірка змін

У репозиторії пакета:

```sh
composer validate --strict
find src -type f -name '*.php' -exec php -l {} \;
```

У тестовому Laravel-застосунку встановіть перевірену ревізію пакета. Перевірте discovery, міграцію на окремій БД, генератори, публікацію ресурсів та відкриття обох маршрутів консолі для гостя, користувача без дозволу й оператора. Запустіть suite застосунку. При зміні Telegram або Gemini перевірте успішну й помилкову відповіді через HTTP fake.

Окремого PHPUnit suite у репозиторії пакета поки немає. Зафіксовані версії та сценарії споживачів перевіряйте в їхніх репозиторіях.

## Ліцензія

[MIT](LICENSE).
