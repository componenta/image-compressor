# Componenta Image Compressor

[English](README.md)

Повторное сжатие статических растровых изображений без смены формата. Для смены формата используйте [Image Converter](https://github.com/componenta/image-converter).

## Установка

```sh
composer require componenta/image-compressor componenta/gd-image-processor
```

Требования: PHP 8.4 или новее в пределах ветки 8.x. Расширения `gd` и `exif` нужны только при установке реализации GD. Зависимости: Componenta Config 4, [Componenta File Reader 1](https://github.com/componenta/file-reader), [Componenta Stream Reader 1](https://github.com/componenta/stream-reader) и MIME Type Detector 3.

Документация для версии 2.x. [Переход с предыдущей версии](UPGRADE.md).

Пространство имён: `Componenta\Image\Compressor`.

Встроенные кодеки GD используют [componenta/gd-image-processor](https://github.com/componenta/gd-image-processor), который устанавливается явно для встроенных обработчиков. Для собственных обработчиков достаточно `componenta/image-compressor`. Без реализации GD фабрика не регистрирует встроенные обработчики, а их прямой вызов завершается исключением сжатия. Независимый контракт обработки предоставляет [componenta/image-processing](https://github.com/componenta/image-processing).

## Быстрый старт

```php
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\ImageCompressionOptions;

$compressor = ImageCompressor::createDefault();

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

### [`ImageCompressor`](src/ImageCompressor.php)

Выбирает первый зарегистрированный компрессор, поддерживающий исходный формат.

#### `__construct()`

`__construct(iterable $compressors = [], MimeTypeDetectorInterface $detector = new FinfoDetector(), ImageProcessingLimits $limits = new ImageProcessingLimits())`

Создаёт сервис с указанными обработчиками.

| Аргумент | Описание |
| --- | --- |
| `$compressors` | Набор обработчиков `ImageCompressorInterface` в порядке выбора. По умолчанию пустой. |
| `$detector` | Определяет MIME-тип исходного изображения. По умолчанию `FinfoDetector`. |
| `$limits` | Ограничения входного и выходного размера; по умолчанию стандартные. |

#### `createDefault()`

`createDefault(MimeTypeDetectorInterface $detector = new FinfoDetector(), ImageProcessingLimits $limits = new ImageProcessingLimits()): self`

Статическая фабрика создаёт экземпляр со всеми встроенными обработчиками, доступными в установленной сборке GD. Обычный конструктор по умолчанию создаёт пустой реестр.

| Аргумент | Описание |
| --- | --- |
| `$detector` | Детектор MIME-типа; по умолчанию `FinfoDetector`. |
| `$limits` | Ограничения для оркестратора и всех созданных обработчиков. |

**Возвращает:** `ImageCompressor`.

#### `compress()`

`compress(string|StreamInterface $source, ?ImageCompressionOptions $options = null): CompressedImage`

Повторно кодирует изображение без смены формата.

| Аргумент | Описание |
| --- | --- |
| `$source` | Байты изображения или поток PSR-7. Не путь к файлу. |
| `$options` | Настройки операции. `null` — настройки обработчика по умолчанию. |

**Возвращает:** `CompressedImage` — байты и метаданные результата.

**Исключения:** `CompressionExceptionInterface`, `CompressionStreamExceptionInterface`.

#### `compressFile()`

`compressFile(string $path, ?ImageCompressionOptions $options = null): CompressedImage`

Сжимает изображение из локального файла, не изменяя его.

| Аргумент | Описание |
| --- | --- |
| `$path` | Путь к обычному локальному файлу. URL и обёртки потоков не поддерживаются. |
| `$options` | Настройки операции. `null` — настройки обработчика по умолчанию. |

**Возвращает:** `CompressedImage` — байты и метаданные результата.

**Исключения:** `CompressionExceptionInterface`, `CompressionFileExceptionInterface`.

Чтение ограничено `maxInputBytes`. Символьные ссылки на обычные файлы разрешены. Проверка права доступа к пути — обязанность приложения.

#### `canCompressFormat()`

`canCompressFormat(string $mimeType): bool`

Проверяет, зарегистрирован ли обработчик для исходного MIME-типа. Не читает изображение, не вызывает MIME-детектор и не выполняет обработку.

| Аргумент | Описание |
| --- | --- |
| `$mimeType` | MIME-тип исходного изображения без параметров, например `image/jpeg`. Регистр букв не учитывается; известные псевдонимы поддерживаются обработчиками. |

**Возвращает:** `true`, если зарегистрирован подходящий обработчик и он поддерживает исходный формат; иначе `false`. Некорректный MIME-тип, шаблоны MIME и значения с параметрами возвращают `false`.

Метод учитывает доступность нужных кодеков при использовании встроенных обработчиков. Подходит для выбора формата без чтения изображения.

#### `canCompress()`

`canCompress(string|StreamInterface $source): bool`

Предварительно проверяет наличие подходящего обработчика.

| Аргумент | Описание |
| --- | --- |
| `$source` | Байты изображения или поток PSR-7. Не путь к файлу. |

**Возвращает:** `true`, если определён MIME-тип изображения и найден подходящий компрессор. `false` — если формат недоступен, чтение или определение типа не удалось, превышен входной лимит либо поток не поддерживает позиционирование.

**Исключения:** `CompressionStreamPositionRestoreExceptionInterface`.

Положительный результат не гарантирует успешную обработку. Не нужно вызывать этот метод перед каждой операцией: `compress()` проверяет источник самостоятельно.

#### `canCompressFile()`

`canCompressFile(string $path): bool`

Проверяет возможность сжатия изображения из локального файла. Не изменяет файл и не выполняет обработку.

| Аргумент | Описание |
| --- | --- |
| `$path` | Путь к обычному локальному файлу. URL и обёртки потоков не поддерживаются. |

**Возвращает:** `true`, если файл удалось прочитать в пределах `maxInputBytes`, определить MIME-тип и найти подходящий обработчик; иначе `false`. Отсутствующий или недоступный файл, недопустимый путь, обычные ошибки чтения, превышение входного лимита и неподдерживаемый формат возвращают `false`.

**Исключения:** `CompressionFileCloseException` при сбое закрытия собственного файлового дескриптора.

Символьные ссылки на обычные файлы допустимы. Проверка прав доступа к пути — обязанность приложения. Положительный результат не гарантирует успешную обработку: содержимое, размеры и параметры проверяются при выполнении операции.

#### `addCompressor()`

`addCompressor(ImageCompressorInterface $compressor): void`

Добавляет обработчик в конец списка. При совпадении форматов используется первый подходящий обработчик.

| Аргумент | Описание |
| --- | --- |
| `$compressor` | Реализация `ImageCompressorInterface`. |

### Обработчики

Встроенные обработчики находятся в `Componenta\Image\Compressor\Codec`. При известном исходном формате можно вызвать компрессор напрямую.

```php
use Componenta\Image\Compressor\Codec\GdJpegCompressor;

$codec = new GdJpegCompressor(defaultQuality: 85);
$image = $codec->compress($source);
```

Здесь `$source` — байты изображения или поток PSR-7.

Аргументы конструкторов встроенных обработчиков:

| Аргумент | Тип | Описание |
| --- | --- | --- |
| `defaultQuality` | `int` | JPEG, WebP, AVIF: качество от 0 до 100. Значения по умолчанию указаны в таблице форматов. |
| `defaultCompressionLevel` | `int` | PNG: уровень сжатия от 0 до 9, по умолчанию 6. |
| `limits` | `ImageProcessingLimits` | Ограничения ресурсов; по умолчанию стандартные. |
| `processor` | `?ImageProcessorInterface` | Процессор, совместимый с настройками кодирования GD; по умолчанию установленная реализация GD. |

**Исключения:** `CompressionConfigurationException`.

### [`ImageCompressorInterface`](src/ImageCompressorInterface.php)

Контракт обработчика. Реализуйте его для добавления собственного формата или способа обработки.

#### `compress()`

`compress(string|StreamInterface $source, ?ImageCompressionOptions $options = null): CompressedImage`

Сжимает изображение в исходном формате.

| Аргумент | Описание |
| --- | --- |
| `$source` | Байты изображения или поток PSR-7. Не путь к файлу. |
| `$options` | Настройки операции. `null` — настройки обработчика по умолчанию. |

**Возвращает:** `CompressedImage` — байты и метаданные результата.

**Исключения:** `CompressionExceptionInterface`, `CompressionStreamExceptionInterface`.

#### `supports()`

`supports(string $mimeType): bool`

Проверяет поддержку известного исходного MIME-типа без чтения изображения. Встроенные обработчики также учитывают доступность нужных кодеков GD.

| Аргумент | Описание |
| --- | --- |
| `$mimeType` | Исходный MIME-тип, например `image/jpeg`. |

**Возвращает:** `true`, если формат поддерживается; иначе `false`.

Оркестратор вызывает этот метод самостоятельно. Он не проверяет содержимое файла или ограничения размеров.

Собственный обработчик передаётся в конструктор или регистрируется через `addCompressor()`. При вызове оркестратором он получает байты изображения и отвечает за корректность результата, параметры и ограничения обработки.

### [`ImageCompressionOptions`](src/ImageCompressionOptions.php)

Неизменяемые параметры операции.

| Параметр | Форматы | Тип / по умолчанию | Описание |
| --- | --- | --- | --- |
| `quality` | JPEG, WebP, AVIF | `?int` / `null` | Качество от 0 до 100. |
| `compressionLevel` | PNG | `?int` / `null` | Уровень сжатия от 0 до 9; не меняет качество кодирования PNG. |
| `avifSpeed` | AVIF | `?int` / `null` | Скорость от 0 до 10; меньше — медленнее, с упором на сжатие. |
| `onlyIfSmaller` | Все | `bool` / `false` | Вернуть исходные байты, если сжатие не уменьшило размер. |

`null` использует настройку обработчика; стандартную скорость AVIF выбирает GD. Недопустимые сочетания и значения отклоняются.

**Исключения:** `CompressionException`.

`onlyIfSmaller: true` не отменяет лимит выходных данных при кодировании. Возврат исходных байтов сохраняет их метаданные и дополнительные данные. Без этой настройки уменьшение размера не гарантируется.

### [`CompressedImage`](src/CompressedImage.php)

Результат операции. Все свойства доступны только для чтения.

| Свойство | Тип | Описание |
| --- | --- | --- |
| `content` | `string` | Байты изображения. |
| `mimeType` | `string` | MIME-тип, например `image/webp`. |
| `extension` | `string` | Расширение без точки, например `webp`. |
| `size` | `int` | Размер в байтах. |

Создание собственного результата: `new CompressedImage($content, $mimeType, $extension)`. Содержимое должно быть непустым; MIME-тип изображения — без параметров; расширение — корректным и соответствующим известному формату. MIME-тип и расширение приводятся к нижнему регистру. Проверка метаданных не подтверждает корректность байтов.

**Исключения:** `CompressionException`.

### [`ImageProcessingLimits`](https://github.com/componenta/image-processing/blob/main/src/ImageProcessingLimits.php)

Неизменяемые ограничения ресурсов. Все значения должны быть положительными.

| Параметр | Тип | По умолчанию | Описание |
| --- | --- | --- | --- |
| `maxInputBytes` | `int` | `33554432` | Максимальный входной размер (32 МиБ). |
| `maxPixels` | `int` | `16000000` | Максимальное количество пикселей. |
| `maxWidth` | `int` | `8192` | Максимальная ширина. |
| `maxHeight` | `int` | `8192` | Максимальная высота. |
| `maxOutputBytes` | `int` | `67108864` | Максимальный выходной размер (64 МиБ). |

Недопустимые значения лимитов приводят к `InvalidArgumentException`.

При ручной настройке передавайте один объект ограничений оркестратору и обработчикам:

```php
use Componenta\Image\Processing\ImageProcessingLimits;
use Componenta\Image\Compressor\ImageCompressor;
use Componenta\Image\Compressor\Codec\GdJpegCompressor;

$limits = new ImageProcessingLimits(maxInputBytes: 8 * 1024 * 1024);
$compressor = new ImageCompressor(
    [new GdJpegCompressor(limits: $limits)],
    limits: $limits,
);
```

Оркестратор ограничивает размер данных в байтах; обработчики также ограничивают геометрию изображения. Эти ограничения не гарантируют абсолютный предел памяти или времени. Для недоверенных загрузок необходимы дополнительные ограничения ресурсов и проверка входных данных.

## Работа с потоками

Поток с поддержкой позиционирования читается с начала, его исходная позиция восстанавливается и при успехе, и при ошибке. Поток без поддержки позиционирования читается однократно с текущей позиции; предварительная проверка его не читает.

## Исключения

Исключения находятся в `Componenta\Image\Compressor\Exception`. Перехватывайте нужную категорию по интерфейсу.

| Интерфейс | Описание |
| --- | --- |
| `CompressionExceptionInterface` | Ошибки обработки, неподдерживаемые форматы и параметры, превышение лимитов, некорректная конфигурация. |
| `CompressionFileExceptionInterface` | Ошибки пути и файлового ввода-вывода. |
| `CompressionStreamExceptionInterface` | Ошибки чтения и позиционирования потока. |
| `CompressionStreamPositionRestoreExceptionInterface` | Не удалось восстановить позицию потока. Наследует интерфейс ошибок потока. |

| Конкретное исключение | Описание |
| --- | --- |
| `CompressionException` | Ошибка операции, параметров или результата. |
| `CompressionConfigurationException` | Некорректная конфигурация. Наследует `InvalidArgumentException`. |
| `CompressionFileUnavailableException` | Файл отсутствует или путь недоступен. |
| `CompressionInvalidFileException` | Недопустимый путь или тип файла. |
| `CompressionFileReadException` | Ошибка открытия, чтения или закрытия файла. |
| `CompressionFileCloseException` | Ошибка закрытия собственного файла; наследует `CompressionFileReadException`. |
| `CompressionStreamException` | Ошибка чтения потока. |
| `CompressionStreamPositionRestoreException` | Ошибка восстановления позиции потока. |

Превышение лимита размера файла — ошибка обработки, а не файлового ввода-вывода. Причина ошибки, если она сохранена, доступна через `getPrevious()`. При ошибке восстановления позиции потока или закрытия файла предшествующее исключение чтения доступно в `readFailure`.

```php
use Componenta\Image\Compressor\Exception\CompressionExceptionInterface;
use Componenta\Image\Compressor\Exception\CompressionFileExceptionInterface;

try {
    $image = $compressor->compressFile('photo.jpg');
} catch (CompressionFileExceptionInterface $error) {
    // Ошибка доступа к источнику.
} catch (CompressionExceptionInterface $error) {
    // Ошибка обработки изображения.
}
```

## Ограничения форматов

- Поддерживаются только статические изображения. GIF, APNG, анимированные WebP и последовательности AVIF не поддерживаются.
- Ориентация JPEG из EXIF применяется при повторном кодировании.
- Сохранение метаданных, цветовых профилей, HDR и исходной глубины цвета не гарантируется. Дополнительные данные вне контейнера JPEG или WebP удаляются при перекодировании.
- 16-битные PNG не поддерживаются.
- Значения прозрачности PNG могут измениться на единицу; низкое качество AVIF также влияет на точность прозрачности.
- AVIF с преобразованиями отображения основного изображения (поворот, отражение, кадрирование, изменение пропорций) отклоняется, если эти преобразования меняют изображение. AVIF с дорожками требует основной марки `avif`.

Для длительно работающих процессов используйте сборку GD с исправлением [утечки памяти при кодировании AVIF](https://github.com/libgd/libgd/pull/832), либо изолируйте кодирование AVIF в отдельных процессах.

## Интеграция с контейнером зависимостей

Поставщик конфигурации `Componenta\Image\Compressor\ImageCompressorConfigProvider` регистрирует `ImageCompressor` и четыре встроенных обработчика. Оркестратор использует доступные встроенные обработчики и сохраняет пользовательские замены. После загрузки конфигурации получите сервис из контейнера PSR-11:

```php
$compressor = $container->get(ImageCompressor::class);
```

Зарегистрируйте `ImageProcessingLimits::class` для настройки пределов стандартных фабрик и `MimeTypeDetectorInterface::class` для собственного детектора (по умолчанию `FinfoDetector`). Переопределённые обработчики сохраняют собственные настройки. Все пять вызываемых фабрик принимают `ContainerValue` из Config 4 согласно соглашению DI 6. При отсутствии привязки используются значения по умолчанию; существующая привязка проверяется по ожидаемому контракту. Недопустимая привязка (в том числе `null`) приводит к `Componenta\Config\Exception\InvalidContainerValueException`. Для самостоятельного `createDefault()` контейнер не требуется.

## Лицензия

[MIT](LICENSE).

### Обработчик независимого процессора

`Codec\ProcessorCompressor::__construct(ImageProcessorInterface $processor, ImageProcessingOptions $processing, string $extension, ImageProcessingLimits $limits = new ImageProcessingLimits())` адаптирует произвольный процессор к реестру сжатия. Некорректное или несовместимое расширение результата отклоняется в конструкторе, до обработки источника. В настройках задайте ровно один исходный MIME-тип, совпадающий с целевым, без геометрических операций. Передайте обработчик конструктору `ImageCompressor` или зарегистрируйте через `addCompressor()`. Настройки вызова принимают `encodingOptions: ImageEncodingOptionsInterface` и `onlyIfSmaller`; целевой MIME-тип настроек должен совпадать с форматом обработчика. Универсальный обработчик не интерпретирует поля качества, уровня и скорости; их смысл определяет реализация процессора. Обработчики GD тоже принимают явные настройки, например `GdEncodingOptions` для WebP без потерь.

Сжатие с пустым реестром обработчиков завершается ошибкой до чтения источника. Явные параметры кодирования должны соответствовать определённому исходному формату, в том числе при использовании сторонних обработчиков.
