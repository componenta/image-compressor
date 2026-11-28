# Componenta Image Compressor

[English](README.md)

Повторное сжатие статических растровых изображений без смены формата. Для смены формата используйте [Image Converter](https://github.com/componenta/image-converter).

## Установка

```sh
composer require componenta/image-compressor
```

Требования: PHP 8.4 или новее в пределах ветки 8.x, расширения `gd` и `exif`. Зависимости: Componenta Config 4 и MIME Type Detector 2.

Документация для версии 2.x. [Переход с предыдущей версии](UPGRADE.md).

Публичные классы находятся в `Componenta\Image\Compressor`; обработчики — в `Componenta\Image\Compressor\Codec`, контракты — в `Componenta\Image\Compressor\Contract`, исключения — в `Componenta\Image\Compressor\Exception`. Фабрики находятся в `Componenta\Image\Compressor\Factory`.

## Быстрый старт

```php
use Componenta\Detector\FinfoDetector;
use Componenta\Image\Compressor\Codec\GdAvifCompressor;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;
use Componenta\Image\Compressor\Codec\GdPngCompressor;
use Componenta\Image\Compressor\Codec\GdWebPCompressor;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressionOptions;

$compressor = new ImageCompressor(new FinfoDetector(), [
    new GdJpegCompressor(),
    new GdPngCompressor(),
    new GdWebPCompressor(),
    new GdAvifCompressor(),
]);

$image = $compressor->compressFile(
    'photo.jpg',
    new ImageCompressionOptions(quality: 85, onlyIfSmaller: true),
);

file_put_contents('compressed.jpg', $image->content);
```

`compressFile()` принимает путь к локальному файлу; `compress()` — байты изображения или поток PSR-7. Оркестратор определяет MIME-тип по содержимому и выбирает зарегистрированный обработчик.

## Поддерживаемые форматы

| Формат | Класс | По умолчанию |
| --- | --- | --- |
| JPEG | `GdJpegCompressor` | `quality: 82` |
| PNG | `GdPngCompressor` | `compressionLevel: 6` |
| WebP | `GdWebPCompressor` | `quality: 80` |
| AVIF | `GdAvifCompressor` | `quality: 80` |

Каждый встроенный обработчик принимает только свой формат. Допустимы известные псевдонимы MIME-типов, например `image/pjpeg` для JPEG и `image/x-png` для PNG.

## Публичный API

### `ImageCompressor`

Сигнатуры публичных методов и свойств:

```php
public function __construct(
    MimeTypeDetectorInterface $detector,
    iterable $compressors = [],
    ImageCompressionLimits $limits = new ImageCompressionLimits(),
);
public function compress(
    string|StreamInterface $source,
    ?ImageCompressionOptions $options = null,
): CompressedImage;
public function compressFile(
    string $path,
    ?ImageCompressionOptions $options = null,
): CompressedImage;
public function canCompress(string|StreamInterface $source): bool;
public function addCompressor(ImageCompressorInterface $compressor): void;
```

`addCompressor()` добавляет обработчик в конец списка. Выбирается первый зарегистрированный обработчик, для которого `supports()` возвращает `true`.

`canCompress()` нужен для предварительной проверки, например при выборе доступной операции в интерфейсе приложения. Он читает байты или поток, определяет MIME-тип и проверяет, есть ли подходящий компрессор. Возвращает `false`, если обработчик не поддерживает исходный формат, содержимое не удалось прочитать или определить его MIME-тип, либо превышен входной лимит. Поток без поддержки позиционирования не читается. Положительный результат не гарантирует успешной обработки: геометрия, целостность изображения, параметры и выходной лимит проверяются при выполнении операции.

`supports()` используется на уровне конкретного обработчика, когда исходный MIME-тип уже известен. Например, `$codec->supports('image/jpeg')` проверяет поддержку формата и наличие необходимых кодеков GD без чтения изображения. Оркестратор сам вызывает `supports()` при выборе обработчика.

Необязательно вызывать `canCompress()` перед `compress()` или `compressFile()`: операция сама выполняет необходимые проверки. Предварительный вызов повторно читает источник и определяет MIME-тип.

`compressFile()` читает обычный локальный файл в пределах `maxInputBytes`, закрывает его и возвращает `CompressedImage`, не изменяя исходный файл. URL, обёртки потоков и специальные файлы не поддерживаются; символьные ссылки на обычные файлы допустимы. Проверка права доступа к пути остаётся обязанностью приложения.

### Прямое использование обработчика

При известном формате можно обойтись без оркестратора:

```php
$source = file_get_contents('photo.jpg');
if ($source === false) {
    throw new \RuntimeException('Не удалось прочитать изображение.');
}

$codec = new GdJpegCompressor(defaultQuality: 85);
if ($codec->supports('image/jpeg')) {
    $image = $codec->compress($source);
}
```

Все встроенные обработчики реализуют `ImageCompressorInterface`. Для JPEG, WebP и AVIF начальное качество задаётся параметром конструктора `defaultQuality`, для PNG — `defaultCompressionLevel`. Все конструкторы принимают `limits`.

### `ImageCompressionOptions`

| Параметр | Форматы | Значение |
| --- | --- | --- |
| `quality` | JPEG, WebP, AVIF | `int` от 0 до 100. Качество кодирования. |
| `compressionLevel` | PNG | `int` от 0 до 9. Уровень сжатия, а не качество изображения. |
| `avifSpeed` | AVIF | `int` от 0 до 10. Меньше — медленнее, с упором на сжатие. |
| `onlyIfSmaller` | Все | `bool`, по умолчанию `false`. Вернуть исходные байты, если повторное кодирование не уменьшило размер. |

Для числовых параметров `null` (по умолчанию) означает настройки обработчика; скорость AVIF в этом случае выбирает GD. Неподдерживаемые параметры и значения вне допустимого диапазона отклоняются.

При `onlyIfSmaller: true` сначала выполняется кодирование. Если оно превышает выходной лимит, операция завершается ошибкой, даже когда исходный файл укладывается в лимит. Возврат исходных байтов может сохранить метаданные и дополнительные данные; не включайте эту настройку, если перекодирование обязательно для обработки пользовательских загрузок. Без неё уменьшение размера не гарантируется.

### `CompressedImage`

| Свойство | Значение |
| --- | --- |
| `content: string` | Байты результата. |
| `mimeType: string` | MIME-тип, например `image/webp`. |
| `extension: string` | Расширение без точки, например `webp`. |
| `size: int` | Размер в байтах. |

Создание результата: `new CompressedImage($content, $mimeType, $extension)`. Свойства доступны только для чтения. Содержимое должно быть непустым, MIME-тип — конкретным типом изображения без параметров, расширение — корректным и соответствующим известному MIME-типу. Для неизвестного справочнику формата допустимо своё корректное расширение. MIME-тип и расширение приводятся к нижнему регистру. Проверка метаданных не подтверждает корректность байтов или безопасность пути сохранения.

## Потоки и ограничения ресурсов

Поток с поддержкой позиционирования читается с начала; исходная позиция восстанавливается при успехе и при ошибке. Поток без поддержки позиционирования читается однократно с текущей позиции, а `canCompress()` возвращает `false`, не читая его.

Неизменяемые настройки `ImageCompressionLimits`:

| Параметр | По умолчанию |
| --- | ---: |
| `maxInputBytes` | 33 554 432 (32 МиБ) |
| `maxOutputBytes` | 67 108 864 (64 МиБ) |
| `maxPixels` | 16 000 000 |
| `maxWidth` | 8 192 |
| `maxHeight` | 8 192 |

Все пределы должны быть положительными. Оркестратор проверяет входной и выходной размер в байтах; геометрию и собственные пределы проверяет обработчик. При ручной настройке передавайте один объект ограничений обоим:

```php
$limits = new ImageCompressionLimits(maxInputBytes: 8 * 1024 * 1024);
$compressor = new ImageCompressor(
    new FinfoDetector(),
    [new GdJpegCompressor(limits: $limits)],
    limits: $limits,
);
```

Ограничения не гарантируют абсолютный предел нативной памяти или времени обработки. Для недоверенных загрузок используйте проверку входных данных, изоляцию процессов и ограничения ресурсов.

## Ошибки

Перехватывайте исключения по интерфейсам: категории ошибок не пересекаются.

| Интерфейс | Причина |
| --- | --- |
| `CompressionExceptionInterface` | Неподдерживаемый формат или параметры, повреждённое изображение, превышение лимитов, ошибки сжатия или конфигурации. |
| `CompressionFileExceptionInterface` | Ошибка доступа к файлу, недопустимый путь или ошибка файлового ввода-вывода в `compressFile()`. |
| `CompressionStreamExceptionInterface` | Ошибка чтения или позиционирования переданного потока. |

Файловые ошибки реализованы классами `CompressionFileUnavailableException` (путь не удалось разрешить или файл недоступен), `CompressionInvalidFileException` (недопустимый путь или тип файла) и `CompressionFileReadException` (ошибка открытия, чтения или закрытия). PHP не всегда позволяет надёжно различить отсутствие файла и отказ в доступе при разрешении пути. Превышение лимита размера файла относится к ошибкам сжатия, а не файлового ввода-вывода.

`CompressionConfigurationException` реализует `CompressionExceptionInterface` и наследует `InvalidArgumentException`. `CompressionStreamPositionRestoreExceptionInterface` наследует `CompressionStreamExceptionInterface`: позиция потока не гарантирована, исходная ошибка чтения доступна в `readFailure`, ошибка восстановления — через `getPrevious()`. В отличие от обычных ошибок чтения, эта ошибка не подавляется методом `canCompress()`.

```php
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionFileExceptionInterface;

try {
    $image = $compressor->compressFile('photo.jpg');
} catch (CompressionFileExceptionInterface $error) {
    // Ошибка доступа к источнику.
} catch (CompressionExceptionInterface $error) {
    // Ошибка сжатия.
}
```

## Особенности обработки

- Встроенные обработчики работают со статическими изображениями. GIF, APNG, анимированный WebP и последовательности AVIF не поддерживаются. Проверка структуры не заменяет полную валидацию изображения.
- Ориентация JPEG из EXIF применяется при перекодировании.
- Сохранение метаданных, цветовых профилей, HDR и исходной глубины цвета не гарантируется. Дополнительные данные после конца JPEG или за пределами контейнера WebP удаляются при перекодировании.
- GD хранит прозрачность с семибитной точностью; восьмибитное значение альфа-канала PNG может измениться на единицу. Низкое качество AVIF также может влиять на точность прозрачности.
- 16-битные PNG не сжимаются, поскольку GD не сохраняет их глубину цвета. Палитра и цветовой ключ PNG сохраняются при поддержке GD.
- AVIF с ненейтральными преобразованиями отображения основного изображения (поворот, отражение, кадрирование, изменение пропорций пикселей) отклоняется. AVIF с дорожками требует основной марки `avif`.

**AVIF в долгоживущих процессах.** В некоторых сборках libgd имеется [утечка нативной памяти при кодировании AVIF](https://github.com/libgd/libgd/pull/832). Используйте исправленную сборку; до обновления не регистрируйте кодировщик AVIF либо выполняйте кодирование в изолированных процессах с ограниченным временем жизни.

## Собственные обработчики

Реализуйте `ImageCompressorInterface`:

```php
interface ImageCompressorInterface
{
    /**
     * @throws CompressionExceptionInterface
     * @throws CompressionStreamExceptionInterface
     */
    public function compress(
        string|StreamInterface $source,
        ?ImageCompressionOptions $options = null,
    ): CompressedImage;

    public function supports(string $mimeType): bool;
}
```

Передайте обработчик в конструктор или вызовите `addCompressor($codec)`. При вызове через оркестратор он получает байты, а не исходный поток. Пользовательский обработчик должен сохранять исходный формат, отклонять неподдерживаемые параметры и отвечать за корректность результата, геометрические ограничения и безопасное декодирование.

## Интеграция с контейнером зависимостей

Поставщик конфигурации `Componenta\Image\Compressor\ImageCompressorConfigProvider` регистрирует `ImageCompressor` и четыре встроенных обработчика. После загрузки конфигурации получите сервис из контейнера PSR-11:

```php
$compressor = $container->get(ImageCompressor::class);
```

Зарегистрируйте `ImageCompressionLimits::class` для настройки пределов стандартных фабрик и `MimeTypeDetectorInterface::class` для собственного детектора (по умолчанию `FinfoDetector`). Переопределённые обработчики сохраняют собственные настройки.

## Лицензия

[MIT](LICENSE).
