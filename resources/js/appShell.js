export function appShell() {
    return {
        sidebarOpen: false,
        desktop: window.matchMedia('(min-width: 1024px)').matches,
        media: null,
        onResize: null,
        previousOverflow: '',
        init() {
            this.media = window.matchMedia('(min-width: 1024px)');
            this.onResize = (event) => {
                this.desktop = event.matches;
                if (this.desktop) this.closeSidebar(false);
            };
            this.media.addEventListener('change', this.onResize);
        },
        destroy() {
            this.media?.removeEventListener('change', this.onResize);
            if (this.sidebarOpen) document.body.style.overflow = this.previousOverflow;
        },
        openSidebar() {
            this.previousOverflow = document.body.style.overflow;
            this.sidebarOpen = true;
            document.body.style.overflow = 'hidden';
            this.$nextTick(() => this.$refs.sidebarClose.focus());
        },
        closeSidebar(restoreFocus = true) {
            if (!this.sidebarOpen) return;
            this.sidebarOpen = false;
            document.body.style.overflow = this.previousOverflow;
            if (restoreFocus) this.$nextTick(() => this.$refs.sidebarToggle.focus());
        },
        trapSidebar(event) {
            if (this.desktop || !this.sidebarOpen || event.key !== 'Tab') return;
            const items = [...this.$refs.sidebar.querySelectorAll('a[href], button:not([disabled]), [tabindex="0"]')]
                .filter((element) => element.getClientRects().length);
            const first = items[0];
            const last = items[items.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last?.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first?.focus();
            }
        },
    };
}
