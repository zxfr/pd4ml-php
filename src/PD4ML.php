<?php

declare(strict_types=1);

namespace Pd4ml;

/**
 * An HTML to PDF/DOCX/RTF/Markdown/image converter: `com.pd4ml.PD4ML`, with the v42 layout engine by
 * default.
 *
 * Every method of the Java class is available under its Java name (`setPageSize`, `addStyle`,
 * `useTTF`...). These also take PHP I/O: `readHTML` (a path, URL, {@see Bytes} or a stream
 * resource), `readEML`/`readMHT` (e-mail messages, saved web pages), `writePDF`, `writeDOCX`,
 * `writeRTF` (a path, a stream resource, or the document returned as a string), `renderAsImages`,
 * `monitorProgressWith` (a PHP callable), and the DOM API: `getDocument()` and `layout()` return
 * {@see Dom\Document} and {@see Dom\Layout} objects, Java lists as PHP arrays. The layout engine is
 * chosen by name (`'v42'`, `'v40'`, `'chrome'`); `enableJavaScript()` runs the scripts of a document.
 *
 *     $pd = new PD4ML();
 *     $pd->setPageSize(Java::PageSize()->A4);
 *     $pd->readHtmlString('<h1>Hello</h1>');
 *     $pdf = $pd->writePDF();
 *
 * @mixin PD4MLApi
 */
class PD4ML
{
    /** The layout engine a new converter uses unless told otherwise. */
    public const DEFAULT_ENGINE = 'v42';

    private static bool $warnedNoEngines = false;

    /** The Java object (`com.pd4ml.PD4ML`). */
    public readonly JavaObject $java;
    /** The layout engine chosen (`v42`, `v40`, `chrome`), or null for the build's own. */
    public ?string $engine = null;

    /**
     * @param string|null $license a license serial number or license file URL (null: `pd4ml.lic`
     *        on the classpath or in the working directory, else evaluation mode)
     * @param int|null $htmlWidth the width in pixels the HTML is laid out in
     * @param string|JavaObject|false|null $engine `'v42'`, `'v40'`, `'chrome'` or a `LayoutEngine`; null:
     *        the default (v42 where the build has layout engines, else the build's own); false:
     *        leave the Java default
     */
    public function __construct(?string $license = null, ?int $htmlWidth = null,
                                string|JavaObject|false|null $engine = null)
    {
        $class = Java::PD4ML();
        $this->java = match (true) {
            $license !== null && $htmlWidth !== null => $class->new($license, $htmlWidth),
            $license !== null => $class->new($license),
            $htmlWidth !== null => $class->new($htmlWidth),
            default => $class->new(),
        };
        if ($engine === null) {
            if (Runtime::hasLayoutEngines()) {
                $engine = self::DEFAULT_ENGINE;
            } else {
                $engine = false;
                if (!self::$warnedNoEngines) {
                    self::$warnedNoEngines = true;
                    trigger_error('PD4ML ' . Runtime::version() . ' has no ' . self::DEFAULT_ENGINE
                        . ' layout engine (from 4.2): its own engine is used', E_USER_NOTICE);
                }
            }
        }
        if ($engine !== false) {
            $this->useHtmlRenderer($engine);
        }
    }

    /** Java methods not overridden here. */
    public function __call(string $method, array $args): mixed
    {
        return $this->java->__call($method, $args);
    }

    /** Static Java methods: `PD4ML::getVersion()`. */
    public static function __callStatic(string $method, array $args): mixed
    {
        return Java::PD4ML()->__call($method, $args);
    }

    // ------------------------------------------------------------------------- layout engine

    /**
     * Chooses the layout engine: `'v42'`, `'v40'`, `'chrome'` or a `LayoutEngine`, optionally with
     * the HTML width and engine parameters.
     *
     * `'chrome'` (PD4ML 4.2.1 or newer) takes the layout from a headless Chrome, Chromium or Edge
     * installed on the machine; it needs the browser driver jar (`pd4ml-chrome-<version>.jar`) on
     * the classpath. See {@see isEngineAvailable()}.
     *
     * @throws JavaException `java.lang.IllegalStateException`: `chrome` without the driver jar or
     *         without a browser
     * @throws \RuntimeException `chrome` with a PD4ML build before 4.2.1
     */
    public function useHtmlRenderer(string|JavaObject $engine = self::DEFAULT_ENGINE, ?int $htmlWidth = null,
                                    ?array $params = null): void
    {
        if (!Runtime::hasLayoutEngines()) {
            throw new \RuntimeException('PD4ML ' . Runtime::version()
                . ' has no layout engines to choose from (Constants.LayoutEngine is new in 4.2)');
        }
        $e = is_string($engine) ? self::layoutEngine($engine) : $engine;
        if ($e === null) {
            throw new \RuntimeException(self::needs('the chrome layout engine', '4.2.1'));
        }
        if ($params !== null) {
            $this->java->useHtmlRenderer($e, $htmlWidth ?? -1, array_map('strval', $params));
        } elseif ($htmlWidth !== null) {
            $this->java->useHtmlRenderer($e, $htmlWidth);
        } else {
            $this->java->useHtmlRenderer($e);
        }
        $this->engine = $e->enumName();
    }

    /**
     * Tells whether a layout engine can be used: `'v40'` and `'v42'` always; `'chrome'` when the
     * browser driver jar (`pd4ml-chrome-<version>.jar`) is on the classpath and it finds a Chrome,
     * Chromium or Edge on the machine (PD4ML 4.2.1 or newer; false with an older build).
     *
     *     $pd->useHtmlRenderer($pd->isEngineAvailable('chrome') ? 'chrome' : 'v42');
     *
     * @param string|JavaObject $engine an engine name or a `LayoutEngine`
     */
    public function isEngineAvailable(string|JavaObject $engine): bool
    {
        if (!Runtime::hasLayoutEngines()) {
            return false;
        }
        $e = is_string($engine) ? self::layoutEngine($engine) : $engine;
        if ($e === null) {
            return false;                   // chrome, and the build does not know it
        }
        try {
            return (bool) $this->java->isEngineAvailable($e);
        } catch (JavaException $ex) {
            if (!str_contains($ex->getMessage(), 'NoSuchMethodException')) {
                throw $ex;
            }
            return true;                    // before 4.2.1: the engines the build has are available
        }
    }

    /**
     * Ends the browsers the `chrome` layout engine keeps running between documents (they are
     * reused by the next documents, and end with the bridge's Java process or after a time
     * without work), for an application that wants them gone at a time of its choice. Does
     * nothing with a PD4ML build before 4.2.1, which starts no browsers.
     */
    public static function shutdownBrowserEngine(): void
    {
        try {
            Java::PD4ML()->shutdownBrowserEngine();
        } catch (JavaException $e) {
            if (!str_contains($e->getMessage(), 'NoSuchMethodException')) {
                throw $e;
            }
        }
    }

    /** The `LayoutEngine` of a name; null for `chrome` with a build that does not have it yet. */
    private static function layoutEngine(string $name): ?JavaObject
    {
        try {
            return Java::LayoutEngine()->valueOf($name);
        } catch (JavaException $e) {
            if ($name === 'chrome' && $e->isInstanceOf('java.lang.IllegalArgumentException')) {
                return null;
            }
            throw $e;
        }
    }

    /** "X needs PD4ML V or newer (this is ...)": the message for a member an older build lacks. */
    private static function needs(string $what, string $version): string
    {
        return "$what needs PD4ML $version or newer (this is " . Runtime::version()
            . "): run 'vendor/bin/pd4ml install' to update";
    }

    // ---------------------------------------------------------------------------- JavaScript

    /**
     * Switches the JavaScript of documents on or off (PD4ML 4.2.1 or newer). It is off by
     * default: scripts run only when asked for, here or with the parameter
     * `Constants::PD4ML_JAVASCRIPT` (`pd4ml.javascript=true`). Call it before `readHTML()`: the
     * scripts run once, after the document is read and before it is laid out.
     *
     * With the v42 engine the scripts run inside PD4ML on Mozilla Rhino, whose jar
     * (`org.mozilla:rhino` 1.7.14 or later) has to be on the classpath - without it no script runs
     * and {@see getJavaScriptMessages()} says so; with the chrome engine the browser runs them;
     * the v40 engine never runs scripts. A feature of the DMS and UA editions (without a license
     * scripts run as well; with an STD or PRO license they do not).
     *
     * @throws \RuntimeException with a PD4ML build before 4.2.1
     */
    public function enableJavaScript(bool $enable = true): void
    {
        try {
            $this->java->enableJavaScript($enable);
        } catch (JavaException $e) {
            if (!str_contains($e->getMessage(), 'NoSuchMethodException')) {
                throw $e;
            }
            throw new \RuntimeException(self::needs('enableJavaScript', '4.2.1'), 0, $e);
        }
    }

    /**
     * What the scripts of the document read last printed with `console.log()`, and their errors
     * (`log: ...`, `warn: ...`, `error: ...`), in order; empty when no script ran. Also the reason
     * scripts did not run: no Rhino on the classpath, one that is too old, the license.
     *
     * @return string[]
     * @throws \RuntimeException with a PD4ML build before 4.2.1
     */
    public function getJavaScriptMessages(): array
    {
        try {
            return array_map('strval', Dom\Node::javaList($this->java->getJavaScriptMessages()));
        } catch (JavaException $e) {
            if (!str_contains($e->getMessage(), 'NoSuchMethodException')) {
                throw $e;
            }
            throw new \RuntimeException(self::needs('getJavaScriptMessages', '4.2.1'), 0, $e);
        }
    }

    // --------------------------------------------------------------------------------- input

    /**
     * Reads the document to convert.
     *
     * @param string|Bytes|resource|JavaObject $source a URL (`https://...`, `file:...`), a local
     *        path, the document's bytes ({@see Bytes}), an open stream, or a Java `URL`/`InputStream`
     * @param string|null $baseUrl where relative links resolve (a URL or a local directory/file);
     *        for a path or URL source the default is its own location
     * @param string|null $encoding the document's encoding when it does not declare one
     */
    public function readHTML(mixed $source, ?string $baseUrl = null, ?string $encoding = null): void
    {
        if (is_string($source)) {
            $url = Runtime::toUrl($source);
            $encoding === null ? $this->java->readHTML($url) : $this->java->readHTML($url, $encoding);
            return;
        }
        if ($source instanceof JavaObject && $source->javaClassName() === 'java.net.URL') {
            $encoding === null ? $this->java->readHTML($source) : $this->java->readHTML($source, $encoding);
            return;
        }
        if (is_resource($source)) {
            $source = new Bytes((string) stream_get_contents($source));
        }
        $base = $baseUrl === null ? null : Runtime::toUrl($baseUrl);
        if ($baseUrl === null && $encoding === null) {
            $this->java->readHTML($source);
        } elseif ($encoding === null) {
            $this->java->readHTML($source, $base);
        } else {
            $this->java->readHTML($source, $base, $encoding);
        }
    }

    /** Reads the document from a string of HTML (UTF-8). */
    public function readHtmlString(string $html, ?string $baseUrl = null): void
    {
        $this->readHTML(new Bytes($html), $baseUrl, 'UTF-8');
    }

    /**
     * Reads an e-mail message (`.eml`): a block with its headers and attachments, then the body,
     * with the images it embeds; attachments are embedded in the PDF. Of resources outside the
     * message only `https://` ones load, unless {@see addAllowedResourceLocation()} says otherwise.
     * (`readHTML()` recognizes messages too; this says what the input is, for mail from outside
     * your control.)
     *
     * @param string|Bytes|resource|JavaObject $source a local path or URL, the message's bytes
     *        ({@see Bytes}), an open stream, or a Java `URL`/`InputStream`
     */
    public function readEML(mixed $source): void
    {
        $this->java->readEML(self::mimeSource($source));
    }

    /**
     * Reads a web page saved as a single file (`.mht`, `.mhtml`), with the images, style sheets
     * and fonts saved in it. Resource loading as for {@see readEML()}.
     *
     * @param string|Bytes|resource|JavaObject $source as for {@see readEML()}
     */
    public function readMHT(mixed $source): void
    {
        $this->java->readMHT(self::mimeSource($source));
    }

    /** A Java `URL` for a path or URL string, `Bytes` for a stream; Bytes and Java objects as they are. */
    private static function mimeSource(mixed $source): mixed
    {
        if (is_string($source)) {
            return Runtime::toUrl($source);
        }
        if (is_resource($source)) {
            return new Bytes((string) stream_get_contents($source));
        }
        if ($source instanceof Bytes || $source instanceof JavaObject) {
            return $source;
        }
        throw new \InvalidArgumentException('cannot read from a ' . get_debug_type($source));
    }

    /**
     * Limits resource loading (stylesheets, images, fonts, attachments, and a document read from
     * a URL) to locations whose URL starts with one of these: `https://cdn.example.com/assets/`,
     * `file:/opt/app/templates/` or a local path; `*` matches any characters but `/`. Each call
     * adds to the locations before; until one is added, resources load from anywhere.
     *
     * Local paths (`/opt/app/templates/`, `C:\app\templates\`) are passed as their `file:` URLs.
     *
     * @param string|string[] $locations one location, a comma-separated list, or an array of them
     */
    public function addAllowedResourceLocation(string|array $locations): void
    {
        $list = [];
        foreach ((array) $locations as $entry) {
            foreach (explode(',', (string) $entry) as $location) {
                $location = trim($location);
                if (preg_match('~^[A-Za-z]:[\\\\/]|^[\\\\/]~', $location)) {
                    // a local path: its file: URL (file:/C:/... - PD4ML itself makes file:C:/... of C:/...)
                    $path = str_replace('\\', '/', $location);
                    $location = 'file:' . (str_starts_with($path, '//') ? '//' : ($path[0] === '/' ? '' : '/')) . $path;
                }
                if ($location !== '') {
                    $list[] = $location;
                }
            }
        }
        $this->java->addAllowedResourceLocation(implode(',', $list));
    }

    // ----------------------------------------------------------------------------------- DOM

    /**
     * The document read by `readHTML()` (or `readEML()`/`readMHT()`), to query and change before
     * the output: every later output is laid out from the changed document. The same tree on every
     * call. Needs the v42 layout engine; part of the PD4ML DMS and UA editions (with an STD or PRO
     * license the output carries "PD4ML EVALUATION MODE" banners).
     *
     * @throws JavaException `java.lang.IllegalStateException` before readHTML() or with the v40 engine
     */
    public function getDocument(): Dom\Document
    {
        return Dom\Node::wrap($this->java->getDocument());
    }

    /**
     * Lays the document out into pages as `writePDF()` would, without writing it: page count,
     * where each element is, computed styles. A snapshot: after changing the document, call it
     * again. Needs the v42 engine; edition as for {@see getDocument()}.
     *
     * @throws JavaException `java.lang.IllegalStateException` before readHTML() or with the v40 engine
     */
    public function layout(): Dom\Layout
    {
        return new Dom\Layout($this->java->layout());
    }

    // -------------------------------------------------------------------------------- output

    /**
     * Writes the PDF.
     *
     * @param string|resource|null $target a file path, an open stream; null: the PDF is returned
     * @param string|JavaObject|null $spec a `PdfSpec` (`Java::PdfSpec()->PDFA_2B`, `->PDFX_4`), one
     *        of its keywords (`'pdf/a-2b'`, `'pdf/x-4'`, see `PdfSpec::listKeywords()`), or a format
     *        name: `'PDF'`, `'PDFA'`, `'PDFUA'`, `'PDFX'` (PDF/X-4), `'PDFX3'`, `'PDFX1A'`
     * @throws \InvalidArgumentException an unknown keyword; PDF/X with a PD4ML build without it
     * @return string|null the PDF when no target is given
     */
    public function writePDF(mixed $target = null, string|JavaObject|null $spec = null): ?string
    {
        $spec = Runtime::pdfSpec($spec);
        $out = [];
        $spec === null
            ? Bridge::get()->call($this->java, 'writePDF', [new Output()], $out)
            : Bridge::get()->call($this->java, 'writePDF', [new Output(), $spec], $out);
        return Runtime::deliver($out[0] ?? '', $target);
    }

    /** Writes a DOCX document (see {@see writePDF()} for `$target`). */
    public function writeDOCX(mixed $target = null): ?string
    {
        $out = [];
        Bridge::get()->call($this->java, 'writeDOCX', [new Output()], $out);
        return Runtime::deliver($out[0] ?? '', $target);
    }

    /** Writes an RTF document; `$rtfWmf`: images as WMF (see {@see writePDF()} for `$target`). */
    public function writeRTF(mixed $target = null, bool $rtfWmf = false): ?string
    {
        $out = [];
        Bridge::get()->call($this->java, 'writeRTF', [new Output(), $rtfWmf], $out);
        return Runtime::deliver($out[0] ?? '', $target);
    }

    /**
     * Writes the document as Markdown (GitHub-flavored, UTF-8) for LLM, RAG and search pipelines:
     * the text a reader sees, in reading order, with headings, lists, tables, links, footnotes and
     * image references (v42 engine, PD4ML 4.2.0 or newer). A feature of the DMS and UA editions:
     * with another license, or none, the Markdown carries evaluation notes.
     *
     * @param mixed $target as for {@see writePDF()}; none: the Markdown is returned
     * @param bool $pageMarkers each page starts with `<!-- page N -->`, N being the page of the
     *        PDF the same conversion writes
     * @return string|null the Markdown when no target is given
     */
    public function writeMarkdown(mixed $target = null, bool $pageMarkers = false): ?string
    {
        $out = [];
        try {
            Bridge::get()->call($this->java, 'writeMarkdown', [new Output(), $pageMarkers], $out);
        } catch (JavaException $e) {
            if (!str_contains($e->getMessage(), 'NoSuchMethodException')) {
                throw $e;
            }
            throw new \RuntimeException(self::needs('writeMarkdown', '4.2.0'), 0, $e);
        }
        return Runtime::deliver($out[0] ?? '', $target);
    }

    /**
     * `renderAsImages($format)`: the pages as encoded images (`Constants::PNG24`...), an array of
     * strings; `renderAsImages($dir, $name, $format)`: image files written to a directory;
     * `renderAsImages()`: Java `BufferedImage` objects.
     */
    public function renderAsImages(mixed ...$args): mixed
    {
        if (count($args) === 3 && is_string($args[0])) {
            return $this->java->renderAsImages(Java::cls('java.io.File')->new($args[0]), $args[1], $args[2]);
        }
        return $this->java->renderAsImages(...$args);
    }

    /** The pages as 24-bit PNG images. */
    public function renderPng(): array
    {
        return $this->java->renderAsImages(Java::Constants()->PNG24);
    }

    // ------------------------------------------------------------------------------ progress

    /**
     * Reports conversion progress to a PHP callable `fn(int $messageId, int $progress, ?string
     * $note, int $msec)` or a Java `ProgressListener`.
     */
    public function monitorProgressWith(callable|JavaObject $listener): void
    {
        if (!$listener instanceof JavaObject) {
            $listener = Java::proxy('com.pd4ml.ProgressListener', $listener);
        }
        $this->java->monitorProgressWith($listener);
    }

}
