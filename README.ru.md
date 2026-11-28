# Componenta Image Compressor

[English](README.md)

Повторное сжатие статических растровых изображений без смены формата. Для смены формата используйте [Image Converter](https://github.com/componenta/image-converter).

## Установка

```sh
composer require componenta/image-compressor
```

Требования: PHP 8.4 или новее в пределах ветки 8.x, расширения `gd` и `exif`. Сборка GD должна поддерживать нужные форматы. Зависимости Composer: Componenta Config 4 и MIME Type Detector 2.

Документация для версии 2.x. [Переход с предыдущей версии](UPGRADE.md).

## Быстрый старт

```php
use Componenta\Detector\FinfoDetector;
use Componenta\Image\GdAvifCompressor;
use Componenta\Image\GdJpegCompressor;
use Componenta\Image\GdPngCompressor;
use Componenta\Image\GdWebPCompressor;
use Componenta\Image\${name};
use Componenta\Image\${opt};

$compressor = new ImageCompressor(new FinfoDetector(), [
    new GdJpegCompressor(),
    new GdPngCompressor(),
    new GdWebPCompressor(),
    new GdAvifCompressor(),
]);

$source = file_get_contents('photo.jpg');
if ($source === false) {
    throw new \RuntimeException('Не удалось прочитать изображение.');
}

$image = $compressor->compress(
    $source,
    new ImageCompressionOptions(quality: 85, onlyIfSmaller: true),
);

file_put_contents('compressed.jpg', $image->content);
```

На вход передаются байты изображения или поток PSR-7 (`Psr\Http\Message\StreamInterface`), а не путь к файлу. Оркестратор определяет MIME-тип источника и выбирает зарегистрированный обработчик. При самостоятельном создании `ImageCompressor` используются только обработчики, переданные в конструктор или добавленные позднее.

## Поддерживаемые форматы

| Формат | Класс | По умолчанию |
| --- | --- | --- |
| JPEG | `GdJpegCompressor` | `quality: 82` |
| PNG | `GdPngCompressor` | `compressionLevel: 6` |
| WebP | `GdWebPCompressor` | `quality: 80` |
| AVIF | `GdAvifCompressor` | `quality: 80` |

Каждый встроенный обработчик принимает только свой формат. Допустимы известные псевдонимы MIME-типов, например `image/pjpeg` для JPEG и `image/x-png` для PNG.

Фактическая доступность кодеков зависит от сборки GD.

## Публичный API

### `ImageCompressor`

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
public function canCompress(string|StreamInterface $source): bool;
public function addCompressor(ImageCompressorInterface $compressor): void;
```

`addCompressor()` добавляет обработчик в конец списка. Выбирается первый зарегистрированный обработчик, для которого `supports()` возвращает `true`.

`canCompress()` проверяет возможность выбора обработчика и ограничение входного размера, но не гарантирует успешную обработку конкретного изображения.

### Прямое использование обработчика

При известном формате можно обойтись без оркестратора:

```php
$codec = new GdJpegCompressor(defaultQuality: 85);
if ($codec->supports('image/jpeg')) {
    $image = $codec->compress($source);
}
```

Все встроенные обработчики реализуют `ImageCompressorInterface`. Метод `supports(string $mimeType): bool` проверяет поддержку исходного MIME-типа и наличие нужных кодеков GD. Для JPEG, WebP и AVIF начальное качество задаётся параметром конструктора `defaultQuality`, для PNG — `defaultCompressionLevel`. Все конструкторы принимают `limits`.

### `ImageCompressionOptions`

Неизменяемые настройки операции.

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

Все свойства доступны только для чтения. При создании объекта проверяются непустое содержимое, конкретный MIME-тип изображения без параметров и соответствие расширения известному MIME-типу. Для пользовательских форматов вне стандартного справочника допустимо собственное корректное расширение. Эти проверки не подтверждают корректность самих байтов или безопасность пути сохранения.

## Потоки и ограничения ресурсов

Поток с поддержкой позиционирования читается с начала; исходная позиция восстанавливается при успехе и при ошибке. Поток без поддержки позиционирования читается однократно с текущей позиции, а `canCompress()` возвращает `false`, не читая его.

Неизменяемые настройки `ImageCompressionLimits`:

| Параметр | По умолчанию |
| --- | ---: |
| `maxInputBytes` | 33,554,432 (32 МиБ) |
| `maxOutputBytes` | 67,108,864 (64 МиБ) |
| `maxPixels` | 16,000,000 |
| `maxWidth` | 8,192 |
| `maxHeight` | 8,192 |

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

- `CompressionException` — ошибки чтения, неподдерживаемые форматы и параметры, повреждённые изображения, превышение лимитов и ошибки обработки.
- `CompressionStreamPositionRestoreException` — не удалось восстановить позицию потока; подкласс предыдущего исключения, возможен также при проверке `canCompress()`. Исходная ошибка чтения доступна в `readFailure`, причина восстановления — через `getPrevious()`.
- `InvalidArgumentException` — некорректные пределы ресурсов.

## Особенности обработки

- Поддерживаются только статические изображения. GIF, анимированные PNG (APNG), WebP и последовательности AVIF не поддерживаются. Некорректные контейнеры отклоняются; проверка не является полной валидацией изображения.
- Ориентация JPEG из EXIF применяется при перекодировании.
- Сохранение метаданных, цветовых профилей, HDR и исходной глубины цвета не гарантируется. Дополнительные данные за пределами контейнера JPEG или WebP допускаются и удаляются при перекодировании.
- GD хранит прозрачность с семибитной точностью; восьмибитное значение альфа-канала PNG может измениться на единицу. Низкое качество AVIF также может влиять на точность прозрачности.
- 16-битные PNG не сжимаются, поскольку GD не сохраняет их глубину цвета. Палитра и цветовой ключ PNG сохраняются при поддержке GD.
- AVIF с ненейтральными преобразованиями отображения основного изображения (поворот, отражение, кадрирование, изменение пропорций пикселей) отклоняется. AVIF с дорожками требует основной марки `avif`.

**AVIF в долгоживущих процессах.** В некоторых сборках libgd имеется [утечка нативной памяти при кодировании AVIF](https://github.com/libgd/libgd/pull/832). Используйте исправленную сборку; до обновления исключите AVIF из обработки либо выполняйте кодирование в изолированных процессах с ограниченным временем жизни.

## Собственные обработчики

Реализуйте `ImageCompressorInterface`:

```php
interface ImageCompressorInterface
{
    public function compress(
        string|StreamInterface $source,
        ?ImageCompressionOptions $options = null,
    ): CompressedImage;

    public function supports(string $mimeType): bool;
}
```

Передайте обработчик в конструктор или вызовите `addCompressor($codec)`. При вызове через оркестратор он получает байты, а не исходный поток. Пользовательский обработчик должен сохранять исходный формат, отклонять неподдерживаемые параметры и отвечать за корректность результата, геометрические ограничения и безопасное декодирование.

## Интеграция с контейнером зависимостей

Поставщик конфигурации `Componenta\Image\ImageCompressorConfigProvider` регистрирует `ImageCompressor` и четыре встроенных обработчика. После загрузки конфигурации получите сервис из контейнера PSR-11:

```php
$compressor = $container->get(ImageCompressor::class);
```

Для настройки зарегистрируйте `ImageCompressionLimits::class` в контейнере; стандартные фабрики применят эти пределы к оркестратору и создаваемым обработчикам. Отдельно переопределённый обработчик сохраняет собственные настройки. Можно также зарегистрировать реализацию `MimeTypeDetectorInterface`; иначе используется `FinfoDetector`.

## Лицензия

[MIT](LICENSE).
