document.addEventListener('DOMContentLoaded', function () {
    var radios = document.querySelectorAll('input[name="ngm_item_type"]');
    var photoFields = document.querySelector('.ngm-photo-fields');
    var videoFields = document.querySelector('.ngm-video-fields');

    if (!radios.length || !photoFields || !videoFields) return;

    function toggleFields() {
        var selected = document.querySelector('input[name="ngm_item_type"]:checked');
        if (!selected) return;
        if (selected.value === 'video') {
            photoFields.style.display = 'none';
            videoFields.style.display = 'block';
        } else {
            photoFields.style.display = 'block';
            videoFields.style.display = 'none';
        }
    }

    radios.forEach(function (radio) {
        radio.addEventListener('change', toggleFields);
    });
});
