/**
 * Alpine `modal` component backing `<x-modal>`.
 *
 * Keeps focus-trapping and open/close bookkeeping out of the Blade template.
 * Usage: x-data="modal({ name: 'my-modal', open: false, focusable: false })"
 */
export default ({ name = '', open = false, focusable = false } = {}) => ({
    show: open,

    init() {
        this.$watch('show', (value) => {
            document.body.classList.toggle('overflow-y-hidden', value)

            if (value && focusable) {
                setTimeout(() => this.firstFocusable()?.focus(), 100)
            }
        })
    },

    openModal(detail) {
        if (detail === name) {
            this.show = true
        }
    },

    closeModal(detail) {
        if (detail === undefined || detail === name) {
            this.show = false
        }
    },

    trapTab(event) {
        if (event.shiftKey) {
            this.prevFocusable()?.focus()
        } else {
            this.nextFocusable()?.focus() || this.firstFocusable()?.focus()
        }
    },

    focusables() {
        const selector =
            "a, button, input:not([type='hidden']), textarea, select, details, [tabindex]:not([tabindex='-1'])"

        return [...this.$el.querySelectorAll(selector)].filter((el) => !el.hasAttribute('disabled'))
    },

    firstFocusable() {
        return this.focusables()[0]
    },

    lastFocusable() {
        return this.focusables().slice(-1)[0]
    },

    nextFocusable() {
        return this.focusables()[this.nextFocusableIndex()] || this.firstFocusable()
    },

    prevFocusable() {
        return this.focusables()[this.prevFocusableIndex()] || this.lastFocusable()
    },

    nextFocusableIndex() {
        return (this.focusables().indexOf(document.activeElement) + 1) % (this.focusables().length + 1)
    },

    prevFocusableIndex() {
        return Math.max(0, this.focusables().indexOf(document.activeElement)) - 1
    },
})
