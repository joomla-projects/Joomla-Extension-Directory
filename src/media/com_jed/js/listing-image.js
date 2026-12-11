// Shows the chosen listing image before the form is sent.
document.addEventListener('change', (event) => {
  const input = event.target;

  if (!(input instanceof HTMLInputElement) || !input.classList.contains('jed-listing-image__input')) {
    return;
  }

  const preview = input.closest('.jed-listing-image').querySelector('.jed-listing-image__preview');
  const file = input.files && input.files[0];

  if (!preview || !file || !file.type.startsWith('image/')) {
    return;
  }

  if (preview.dataset.objectUrl) {
    URL.revokeObjectURL(preview.dataset.objectUrl);
  }

  preview.dataset.objectUrl = URL.createObjectURL(file);
  preview.src = preview.dataset.objectUrl;
  preview.hidden = false;
});
