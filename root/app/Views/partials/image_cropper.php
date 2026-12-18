<?php
/**
 * The image cropper of every page (themes/client/js/image-cropper.js, shared with the client app): a file input with data-crop has its picture
 * cropped, resized and encoded in the browser before it is uploaded. Included by the layout.
 */
$cropperKeys = ['title', 'titleLogo', 'counter', 'zoom', 'zoomIn', 'zoomOut', 'rotateLeft', 'rotateRight', 'flip', 'cancel',
    'use', 'upload', 'preparing', 'savedSize', 'logoShape', 'shapeS', 'shapeW', 'blurry', 'tooSmall', 'logoTooSmall', 'unreadable',
    'failed', 'gifFirstFrame', 'circleHint', 'dragHint', 'logoHint', 'sizesFailed'];
$cropperLabels = [];
foreach ($cropperKeys as $cropperKey) {
    $cropperLabels[$cropperKey] = lang('ImageCropper.' . $cropperKey);
}
?>
<script src="<?= assets_url('themes/client/js/image-cropper.js') ?>"></script>
<script>
OtterCropper.configure(<?= json_encode([
    'sizesUrl'    => base_url('admin/image-sizes'),
    'heicDecoder' => assets_url('vendor/heic2any/heic2any.min.js'),
    'labels'      => $cropperLabels,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>);
</script>
