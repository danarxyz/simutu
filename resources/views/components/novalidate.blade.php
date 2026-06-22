{{--
    Disable native browser validation globally for consistent Filament/Livewire validation UI.
    Prevents browser native validation bubble/tooltip (e.g. "Please fill out this field").
--}}
<script>
document.addEventListener('DOMContentLoaded', () => {
    const disableNativeValidation = () => {
        document.querySelectorAll('form').forEach(form => {
            if (!form.hasAttribute('novalidate')) {
                form.setAttribute('novalidate', 'true');
            }
        });
    };

    // Run immediately on load
    disableNativeValidation();

    // Run after Livewire navigates (SPA mode)
    document.addEventListener('livewire:navigated', disableNativeValidation);

    // Monitor DOM changes for dynamically inserted forms (Livewire updates)
    const observer = new MutationObserver((mutations) => {
        let hasNewNodes = false;
        for (const mutation of mutations) {
            if (mutation.addedNodes.length > 0) {
                hasNewNodes = true;
                break;
            }
        }
        if (hasNewNodes) {
            disableNativeValidation();
        }
    });

    observer.observe(document.body, {
        childList: true,
        subtree: true
    });
});
</script>
