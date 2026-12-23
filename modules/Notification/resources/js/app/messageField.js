import Alpine from '../../../../../resources/js/bootstrap/alpine';

// Mirrors Modules\Notification\Services\SmsSegmentCounter (GSM 03.38 basic + extension tables).
const GSM_BASIC = '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?'
    + '¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';
const GSM_EXTENSION = '^{}\\[~]|€\f';

const basic = new Set(Array.from(GSM_BASIC));
const extension = new Set(Array.from(GSM_EXTENSION));
const PLACEHOLDER = /\{\{\s*([a-zA-Z_][a-zA-Z0-9_.]*)\s*\}\}/g;

function parseSamples(raw) {
    if (!raw) {
        return {};
    }

    try {
        const parsed = JSON.parse(raw);

        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
}

function countSms(text) {
    const chars = Array.from(text);
    const unicode = chars.some((char) => !basic.has(char) && !extension.has(char));

    let length = 0;
    if (unicode) {
        for (const char of chars) {
            length += char.codePointAt(0) > 0xffff ? 2 : 1;
        }
    } else {
        for (const char of chars) {
            length += extension.has(char) ? 2 : 1;
        }
    }

    const single = unicode ? 70 : 160;
    const multi = unicode ? 67 : 153;

    let segments = 0;
    let perPart = single;
    if (length > single) {
        segments = Math.ceil(length / multi);
        perPart = multi;
    } else if (length > 0) {
        segments = 1;
    }

    return { unicode, length, segments, perPart };
}

// Template editor (SCR-NTF-004) and broadcast composer (SCR-NTF-009): live preview with sample
// placeholder values and SMS segment counting for the rendered text.
Alpine.data('notificationMessageField', () => ({
    value: '',
    samples: {},
    gsmLabel: 'GSM-7',
    unicodeLabel: 'Unicode',

    init() {
        this.samples = parseSamples(this.$el.dataset.samples);
        this.gsmLabel = this.$el.dataset.gsmLabel || this.gsmLabel;
        this.unicodeLabel = this.$el.dataset.unicodeLabel || this.unicodeLabel;
        this.value = this.$refs.input ? this.$refs.input.value : '';
    },

    insert(event) {
        const name = event.currentTarget.dataset.placeholder;
        const input = this.$refs.input;
        if (!name || !input) {
            return;
        }

        const token = `{{ ${name} }}`;
        const start = input.selectionStart ?? this.value.length;
        const end = input.selectionEnd ?? this.value.length;
        this.value = this.value.slice(0, start) + token + this.value.slice(end);

        this.$nextTick(() => {
            input.focus();
            input.setSelectionRange(start + token.length, start + token.length);
        });
    },

    get preview() {
        return this.value.replace(PLACEHOLDER, (match, name) => {
            const sample = this.samples[name];

            return sample === undefined || sample === null ? '' : String(sample);
        }).trim();
    },

    get counted() {
        return countSms(this.preview);
    },

    get segments() {
        return this.counted.segments;
    },

    get length() {
        return this.counted.length;
    },

    get perPart() {
        return this.counted.perPart;
    },

    get charset() {
        return this.counted.unicode ? this.unicodeLabel : this.gsmLabel;
    },

    get isMultipart() {
        return this.counted.segments > 1;
    },
}));
