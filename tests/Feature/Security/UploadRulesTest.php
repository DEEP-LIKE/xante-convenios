<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

function uploadPasses(string $name, string $content): bool
{
    $path = tempnam(sys_get_temp_dir(), 'xante');
    file_put_contents($path, $content);

    try {
        return Validator::make(
            ['file' => new UploadedFile($path, $name, null, null, true)],
            ['file' => FileUploadConfiguration::rules()],
        )->passes();
    } finally {
        @unlink($path);
    }
}

function imageContent(callable $encoder): string
{
    ob_start();
    $encoder(imagecreatetruecolor(10, 10));

    return ob_get_clean();
}

test('documents and images can be uploaded', function (string $name, string $content) {
    expect(uploadPasses($name, $content))->toBeTrue();
})->with([
    'pdf' => ['ine.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF"],
    'jpg' => ['ine.jpg', fn () => imageContent('imagejpeg')],
    'png' => ['ine.png', fn () => imageContent('imagepng')],
    'webp' => ['ine.webp', fn () => imageContent('imagewebp')],
]);

test('executable or web content is rejected, even when renamed', function (string $name, string $content) {
    expect(uploadPasses($name, $content))->toBeFalse();
})->with([
    'php' => ['script.php', '<?php echo 1;'],
    'php renamed to pdf' => ['script.pdf', '<?php echo 1;'],
    'html' => ['page.html', '<html><script>1</script></html>'],
]);
