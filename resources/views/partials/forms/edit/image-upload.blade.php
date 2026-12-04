@php
    $imageField = $fieldname ?? 'image';
@endphp

@if (isset($item) && $item->{$imageField})
    <div class="form-group{{ $errors->has('image_delete') ? ' has-error' : '' }}">
        <div class="col-md-9 col-md-offset-3">
            <label class="form-control">
                <input type="checkbox" name="image_delete" value="1" @checked(old('image_delete')) aria-label="image_delete">
                {{ trans('general.image_delete') }}
                {!! $errors->first('image_delete', '<span class="alert-msg">:message</span>') !!}
            </label>
        </div>
    </div>
    <div class="form-group">
        <div class="col-md-9 col-md-offset-3">
            <img src="{{ str_starts_with($item->{$imageField}, 'img/') ? asset($item->{$imageField}) : Storage::disk('public')->url($image_path.e($item->{$imageField})) }}" class="img-responsive">
        </div>
    </div>
@endif

<div class="form-group {{ $errors->has($imageField) ? 'has-error' : '' }}">
    <label class="col-md-3 control-label" for="uploadFile">{{ trans('general.image_upload') }}</label>
    <div class="col-md-9">
        <input
            type="file"
            name="{{ $imageField }}"
            class="js-uploadFile"
            id="uploadFile"
            data-maxsize="{{ Helper::file_upload_max_size() }}"
            data-camera-watermark-enabled="{{ isset($item) && $item instanceof \App\Models\Asset ? 'true' : 'false' }}"
            accept="image/*"
            style="display: none"
            aria-label="{{ $imageField }}"
        >

        <button type="button" class="btn btn-default" data-image-upload-trigger="file">
            {{ trans('button.select_file') }}
        </button>
        <button type="button" class="btn btn-success" data-image-upload-trigger="camera">
            <i class="fas fa-camera" aria-hidden="true"></i> {{ trans('button.camera') }}
        </button>
        <input type="hidden" name="camera_capture" value="0">

        <span class="label label-default" id="uploadFile-info"></span>
        <p class="help-block" id="uploadFile-status">
            {{ trans('general.image_filetypes_help', ['size' => Helper::file_upload_max_size_readable()]) }} {{ $help_text ?? '' }}
        </p>
        {!! $errors->first($imageField, '<span class="alert-msg" aria-hidden="true">:message</span>') !!}
    </div>
    <div class="col-md-4 col-md-offset-3" aria-hidden="true">
        <img id="uploadFile-imagePreview" style="max-width: 300px; display: none;" alt="{{ trans('general.alt_uploaded_image_thumbnail') }}">
    </div>
</div>

<script>
    (function () {
        const fileInput = document.getElementById('uploadFile');
        const cameraCapture = fileInput?.parentElement.querySelector('[name="camera_capture"]')
            || fileInput?.closest('.form-group')?.querySelector('[name="camera_capture"]');

        if (!fileInput || !cameraCapture) {
            return;
        }

        const form = fileInput.closest('form');
        const uploadStatus = document.getElementById('uploadFile-status');
        const watermarkEnabled = fileInput.dataset.cameraWatermarkEnabled === 'true';
        const watermarkLogoUrl = @json(asset('img/logo.png'));
        const locationMessages = {
            pending: @json(trans('general.camera_location_pending')),
            captured: @json(trans('general.camera_location_captured')),
            unavailable: @json(trans('general.camera_location_unavailable')),
            failed: @json(trans('general.camera_watermark_failed')),
        };
        const watermarkText = {
            dateTime: @json(trans('general.camera_watermark_datetime', ['datetime' => '__DATETIME__'])),
            location: @json(trans('general.camera_watermark_location', ['location' => '__LOCATION__'])),
            locationUnavailable: @json(trans('general.camera_watermark_location_unavailable')),
        };
        let locationRequestPending = false;
        let locationRequest = Promise.resolve();
        let captureSequence = 0;
        let replayingSubmit = false;
        let watermarkFailed = false;

        const localCaptureTime = () => {
            const date = new Date();
            const pad = (value) => String(value).padStart(2, '0');

            return `${pad(date.getDate())}-${pad(date.getMonth() + 1)}-${date.getFullYear()} ${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`;
        };

        const loadImage = (source) => new Promise((resolve, reject) => {
            const image = new Image();
            image.onload = () => resolve(image);
            image.onerror = () => reject(new Error('Unable to load an image for the camera watermark.'));
            image.src = source;
        });

        const readFileAsDataUrl = (file) => new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => typeof reader.result === 'string'
                ? resolve(reader.result)
                : reject(new Error('Unable to read the camera photo.'));
            reader.onerror = () => reject(reader.error || new Error('Unable to read the camera photo.'));
            reader.readAsDataURL(file);
        });

        const createWatermarkedPhoto = async (file, capturedAt, coordinates) => {
            const [photoDataUrl, logo] = await Promise.all([
                readFileAsDataUrl(file),
                loadImage(watermarkLogoUrl),
            ]);
            const photo = await loadImage(photoDataUrl);
            if (!photo.naturalWidth || !photo.naturalHeight || !logo.naturalWidth || !logo.naturalHeight) {
                throw new Error('The camera photo or watermark logo is empty.');
            }
            const scale = Math.min(1, 600 / photo.naturalHeight);
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(photo.naturalWidth * scale));
            canvas.height = Math.max(1, Math.round(photo.naturalHeight * scale));

            const context = canvas.getContext('2d');
            if (!context) {
                throw new Error('Unable to create a canvas for the camera watermark.');
            }

            context.drawImage(photo, 0, 0, canvas.width, canvas.height);

            const padding = Math.max(8, Math.round(canvas.height * 0.02));
            const fontSize = Math.max(13, Math.round(canvas.height * 0.025));
            const lineHeight = Math.ceil(fontSize * 1.4);
            const logoHeight = Math.min(logo.naturalHeight, lineHeight);
            const logoScale = logoHeight / logo.naturalHeight;
            const logoWidth = logo.naturalWidth * logoScale;
            const gap = Math.max(6, Math.round(fontSize * 0.5));
            const dateLine = watermarkText.dateTime.replace('__DATETIME__', capturedAt);
            const locationLine = coordinates
                ? watermarkText.location.replace('__LOCATION__', coordinates)
                : watermarkText.locationUnavailable;

            context.font = `bold ${fontSize}px Arial, sans-serif`;
            const brandWidth = logoWidth + gap + context.measureText('UI-TrackIN').width;
            context.font = `${fontSize}px Arial, sans-serif`;
            const contentWidth = Math.max(
                brandWidth,
                context.measureText(dateLine).width,
                context.measureText(locationLine).width
            );
            const availableTextWidth = Math.max(1, canvas.width - padding * 2);
            const watermarkWidth = Math.min(canvas.width, Math.ceil(
                padding * 2 + Math.min(contentWidth, availableTextWidth)
            ));
            const watermarkHeight = padding * 2 + lineHeight * 3;
            const top = Math.max(0, canvas.height - watermarkHeight);

            context.fillStyle = 'rgba(0, 0, 0, 0.65)';
            context.fillRect(0, top, watermarkWidth, canvas.height - top);
            context.drawImage(
                logo,
                padding,
                top + padding + Math.max(0, (lineHeight - logoHeight) / 2),
                logoWidth,
                logoHeight
            );

            const maxTextWidth = Math.max(1, canvas.width - padding * 2);
            context.textBaseline = 'top';
            context.fillStyle = '#ffffff';
            context.font = `bold ${fontSize}px Arial, sans-serif`;
            const brandX = Math.min(canvas.width - 1, padding + logoWidth + gap);
            context.fillText('UI-TrackIN', brandX, top + padding + (lineHeight - fontSize) / 2, Math.max(1, canvas.width - brandX - padding));
            context.font = `${fontSize}px Arial, sans-serif`;
            context.fillText(dateLine, padding, top + padding + lineHeight, maxTextWidth);
            context.fillText(locationLine, padding, top + padding + lineHeight * 2, maxTextWidth);

            const blob = await new Promise((resolve, reject) => {
                canvas.toBlob((result) => {
                    if (result) {
                        resolve(result);
                    } else {
                        reject(new Error('Unable to encode the watermarked camera photo.'));
                    }
                }, 'image/jpeg', 0.92);
            });
            const fileName = file.name.replace(/\.[^.]+$/, '') || 'inventory-photo';

            return new File([blob], `${fileName}.jpg`, {
                type: 'image/jpeg',
                lastModified: Date.now(),
            });
        };

        document.querySelectorAll('[data-image-upload-trigger]').forEach((button) => {
            button.addEventListener('click', () => {
                const useCamera = button.dataset.imageUploadTrigger === 'camera';
                fileInput.dataset.captureMode = useCamera ? 'camera' : 'file';

                if (useCamera) {
                    fileInput.setAttribute('capture', 'environment');
                } else {
                    fileInput.removeAttribute('capture');
                }

                fileInput.click();
            });
        });

        fileInput.addEventListener('change', () => {
            const isCameraCapture = fileInput.files.length > 0 && fileInput.dataset.captureMode === 'camera';
            cameraCapture.value = isCameraCapture ? '1' : '0';

            fileInput.removeAttribute('capture');
            delete fileInput.dataset.captureMode;

            const sequence = ++captureSequence;
            locationRequestPending = false;
            watermarkFailed = false;
            replayingSubmit = false;

            if (!isCameraCapture || !watermarkEnabled) {
                return;
            }

            const capturedAt = localCaptureTime();
            locationRequestPending = true;
            uploadStatus.textContent = locationMessages.pending;
            locationRequest = new Promise((resolve) => {
                const finish = async (position = null) => {
                    if (sequence !== captureSequence) {
                        resolve();
                        return;
                    }

                    try {
                        const coordinates = position
                            ? `${position.coords.latitude.toFixed(6)}, ${position.coords.longitude.toFixed(6)}`
                            : null;
                        const watermarkedPhoto = await createWatermarkedPhoto(
                            fileInput.files[0],
                            capturedAt,
                            coordinates
                        );

                        if (sequence === captureSequence) {
                            const transfer = new DataTransfer();
                            transfer.items.add(watermarkedPhoto);
                            fileInput.files = transfer.files;
                            uploadStatus.textContent = position ? locationMessages.captured : locationMessages.unavailable;
                        }
                    } catch (error) {
                        console.error(error);
                        if (sequence === captureSequence) {
                            watermarkFailed = true;
                            uploadStatus.textContent = locationMessages.failed;
                        }
                    } finally {
                        if (sequence === captureSequence) {
                            locationRequestPending = false;
                        }
                        resolve();
                    }
                };

                if (!navigator.geolocation) {
                    finish();
                    return;
                }

                try {
                    navigator.geolocation.getCurrentPosition(
                        (position) => finish(position),
                        () => finish(),
                        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
                    );
                } catch (error) {
                    finish();
                }
            });
        });

        form?.addEventListener('submit', (event) => {
            if (cameraCapture.value === '1' && watermarkFailed) {
                event.preventDefault();
                return;
            }

            if (cameraCapture.value !== '1' || !locationRequestPending || replayingSubmit) {
                return;
            }

            event.preventDefault();
            const sequence = captureSequence;
            locationRequest.then(() => {
                if (sequence !== captureSequence || cameraCapture.value !== '1' || watermarkFailed || replayingSubmit) {
                    return;
                }
                replayingSubmit = true;
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            });
        });
    })();
</script>
