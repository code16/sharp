import DOMPurify from 'dompurify';

/**
 * Mirrors the iframe allowlist of the server sanitizer (FormatsSanitizedValue::sanitizer()).
 * Anything else (on* handlers, srcdoc, unknown flags...) is dropped.
 */
export const allowedIframeAttributes = [
    'allow',
    'allowfullscreen',
    'loading',
    'name',
    'referrerpolicy',
    'sandbox',
    'src',
    'width',
    'height',
    'id',
    'title',
    'aria-label',
    'frameborder',
    'marginwidth',
    'marginheight',
    'scrolling',
    'class',
    'style',
];

const allowedSrcProtocols = ['http:', 'https:'];

export function isSafeIframeSrc(src: string): boolean {
    try {
        const url = new URL(src.trim(), window.location.href);
        return allowedSrcProtocols.includes(url.protocol);
    } catch {
        return false;
    }
}

export function sanitizeIframeAttributes(attributes: { [key: string]: unknown } | null | undefined): { [key: string]: string } {
    return Object.fromEntries(
        Object.entries(attributes ?? {})
            .map(([name, value]) => [name.toLowerCase(), value] as const)
            .filter(([name, value]) => allowedIframeAttributes.includes(name) && typeof value === 'string')
            .filter(([name, value]) => name !== 'src' || isSafeIframeSrc(value as string))
    ) as { [key: string]: string };
}

/**
 * Extract the first iframe of an untrusted HTML snippet, as a sanitized attributes map.
 * Returns null if no iframe was found.
 */
export function parseIframe(html: string | null | undefined): { [key: string]: string } | null {
    if(!html) {
        return null;
    }

    const fragment = DOMPurify.sanitize(html, {
        ALLOWED_TAGS: ['iframe'],
        ALLOWED_ATTR: allowedIframeAttributes,
        FORBID_ATTR: ['srcdoc'],
        RETURN_DOM_FRAGMENT: true,
    });
    const iframe = fragment.querySelector('iframe');

    if(!iframe) {
        return null;
    }

    return sanitizeIframeAttributes(
        Object.fromEntries([...iframe.attributes].map(attr => [attr.name, attr.value]))
    );
}

/**
 * Serialize sanitized attributes back to an iframe HTML string (for the edit textarea),
 * using an inert document so nothing is loaded or executed.
 */
export function serializeIframe(attributes: { [key: string]: string }): string {
    const iframe = document.implementation.createHTMLDocument('').createElement('iframe');
    Object.entries(sanitizeIframeAttributes(attributes))
        .forEach(([name, value]) => iframe.setAttribute(name, value));
    return iframe.outerHTML;
}
