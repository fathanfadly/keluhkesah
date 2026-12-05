/**
 * High-resolution HTML5 Canvas renderer for printable Google Review QR Stand cards.
 * Supports 4 built-in templates + full-bleed custom uploaded background images
 * with dark or light frosted readability overlays.
 * Produces crisp 1200x1740 PNG posters ideal for A5/A6 tabletop acrylic stands.
 */

const WIDTH = 1200;
const HEIGHT = 1740;

function loadImage(src) {
    return new Promise((resolve, reject) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img);
        img.onerror = reject;
        img.src = src;
    });
}

function svgStringToDataUrl(svgString) {
    const encoded = encodeURIComponent(svgString)
        .replace(/'/g, '%27')
        .replace(/"/g, '%22');
    return `data:image/svg+xml;charset=utf-8,${encoded}`;
}

function drawRoundedRect(ctx, x, y, w, h, r) {
    const radius = typeof r === 'number' ? { tl: r, tr: r, br: r, bl: r } : r;
    ctx.beginPath();
    ctx.moveTo(x + radius.tl, y);
    ctx.lineTo(x + w - radius.tr, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + radius.tr);
    ctx.lineTo(x + w, y + h - radius.br);
    ctx.quadraticCurveTo(x + w, y + h, x + w - radius.br, y + h);
    ctx.lineTo(x + radius.bl, y + h);
    ctx.quadraticCurveTo(x, y + h, x, y + h - radius.bl);
    ctx.lineTo(x, y + radius.tl);
    ctx.quadraticCurveTo(x, y, x + radius.tl, y);
    ctx.closePath();
}

function drawCoverImage(ctx, img, targetW, targetH) {
    const imgRatio = img.width / img.height;
    const targetRatio = targetW / targetH;
    let sx = 0;
    let sy = 0;
    let sw = img.width;
    let sh = img.height;

    if (imgRatio > targetRatio) {
        sw = img.height * targetRatio;
        sx = (img.width - sw) / 2;
    } else {
        sh = img.width / targetRatio;
        sy = (img.height - sh) / 2;
    }

    ctx.drawImage(img, sx, sy, sw, sh, 0, 0, targetW, targetH);
}

function drawStar(ctx, cx, cy, outerR, innerR, color) {
    ctx.save();
    ctx.beginPath();
    for (let i = 0; i < 10; i++) {
        const r = i % 2 === 0 ? outerR : innerR;
        const angle = (Math.PI / 5) * i - Math.PI / 2;
        const x = cx + Math.cos(angle) * r;
        const y = cy + Math.sin(angle) * r;
        if (i === 0) ctx.moveTo(x, y);
        else ctx.lineTo(x, y);
    }
    ctx.closePath();
    ctx.fillStyle = color;
    ctx.fill();
    ctx.restore();
}

function drawFiveStars(ctx, centerX, y, size = 36, gap = 20, color = '#FBBF24') {
    const totalWidth = 5 * (size * 2) + 4 * gap;
    const startX = centerX - totalWidth / 2 + size;
    for (let i = 0; i < 5; i++) {
        drawStar(ctx, startX + i * (size * 2 + gap), y, size, size * 0.46, color);
    }
}

async function drawGoogleLogo(ctx, x, y, size) {
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="${size}" height="${size}">
        <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.2-2.27H12v4.51h6.47a5.53 5.53 0 0 1-2.4 3.63v3.01h3.88c2.27-2.09 3.54-5.17 3.54-8.88Z"/>
        <path fill="#34A853" d="M12 24c3.24 0 5.95-1.07 7.94-2.91l-3.88-3.01c-1.07.72-2.45 1.15-4.06 1.15-3.12 0-5.77-2.11-6.71-4.95H1.29v3.1A12 12 0 0 0 12 24Z"/>
        <path fill="#FBBC05" d="M5.29 14.28A7.2 7.2 0 0 1 4.91 12c0-.79.14-1.56.38-2.28v-3.1H1.29A12 12 0 0 0 0 12c0 1.94.46 3.77 1.29 5.38l4-3.1Z"/>
        <path fill="#EA4335" d="M12 4.77c1.76 0 3.34.61 4.59 1.8l3.44-3.44C17.95 1.19 15.24 0 12 0 7.31 0 3.25 2.69 1.29 6.62l4 3.1C6.23 6.88 8.88 4.77 12 4.77Z"/>
    </svg>`;
    const img = await loadImage(svgStringToDataUrl(svg));
    ctx.drawImage(img, x, y, size, size);
}

function drawWrappedText(ctx, text, cx, startY, maxWidth, lineHeight, maxLines = 2) {
    const words = String(text || '').trim().split(/\s+/).filter(Boolean);
    const lines = [];
    let current = '';

    for (const word of words) {
        const test = current ? `${current} ${word}` : word;
        if (ctx.measureText(test).width > maxWidth && current) {
            lines.push(current);
            current = word;
            if (lines.length >= maxLines) break;
        } else {
            current = test;
        }
    }
    if (current && lines.length < maxLines) {
        lines.push(current);
    }

    lines.forEach((line, idx) => {
        ctx.fillText(line, cx, startY + idx * lineHeight);
    });

    return startY + Math.max(lines.length, 1) * lineHeight;
}

export async function renderStandCardToPng({
    template = 'google',
    business,
    qrSvg,
    qrColorHex = '#111827',
    backgroundUrl = null,
    overlayTheme = 'dark', // 'dark' | 'light'
    overlayOpacity = 0.55,
    headline = 'Beri Kami Ulasan di Google',
    ctaTitle = 'Scan QR dengan Kamera HP Anda',
    ctaSubtitle = 'Ulasan jujur Anda sangat berarti untuk meningkatkan kualitas layanan kami.',
    showUrl = true,
}) {
    if (document.fonts?.ready) {
        await document.fonts.ready;
    }

    const canvas = document.createElement('canvas');
    canvas.width = WIDTH;
    canvas.height = HEIGHT;
    const ctx = canvas.getContext('2d');

    const fontFamily = '"Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
    const monoFamily = '"JetBrains Mono", ui-monospace, SFMono-Regular, monospace';
    const brandColor = business.brand_color || '#0F766E';
    const cleanUrl = (business.public_review_url || '').replace(/^https?:\/\//, '');

    const qrImg = await loadImage(svgStringToDataUrl(qrSvg));

    let bgImg = null;
    if (template === 'custom' && backgroundUrl) {
        try {
            bgImg = await loadImage(backgroundUrl);
        } catch {
            bgImg = null;
        }
    }

    const drawQrBox = (topY, frameColor, frameBg = '#FFFFFF', shadow = false) => {
        const boxSize = 660;
        const x = (WIDTH - boxSize) / 2;
        const pad = 44;

        ctx.save();
        if (shadow) {
            ctx.shadowColor = 'rgba(0, 0, 0, 0.28)';
            ctx.shadowBlur = 44;
            ctx.shadowOffsetY = 16;
        }
        drawRoundedRect(ctx, x, topY, boxSize, boxSize, 48);
        ctx.fillStyle = frameBg;
        ctx.fill();
        ctx.shadowColor = 'transparent';

        if (frameColor) {
            ctx.lineWidth = 8;
            ctx.strokeStyle = frameColor;
            ctx.stroke();
        }

        ctx.drawImage(qrImg, x + pad, topY + pad, boxSize - pad * 2, boxSize - pad * 2);
        ctx.restore();

        return topY + boxSize;
    };

    ctx.textAlign = 'center';
    ctx.textBaseline = 'alphabetic';

    if (template === 'custom' && bgImg) {
        // --- CUSTOM PHOTO / POSTER BACKGROUND ---
        drawCoverImage(ctx, bgImg, WIDTH, HEIGHT);

        // Readability overlay
        const isDark = overlayTheme === 'dark';
        const alpha = Math.max(0, Math.min(0.85, Number(overlayOpacity) || 0));

        if (alpha > 0) {
            const grad = ctx.createLinearGradient(0, 0, 0, HEIGHT);
            if (isDark) {
                grad.addColorStop(0, `rgba(10, 10, 12, ${Math.min(0.92, alpha + 0.12)})`);
                grad.addColorStop(0.5, `rgba(10, 10, 12, ${alpha})`);
                grad.addColorStop(1, `rgba(10, 10, 12, ${Math.min(0.92, alpha + 0.16)})`);
            } else {
                grad.addColorStop(0, `rgba(255, 255, 255, ${Math.min(0.94, alpha + 0.14)})`);
                grad.addColorStop(0.5, `rgba(255, 255, 255, ${alpha})`);
                grad.addColorStop(1, `rgba(255, 255, 255, ${Math.min(0.94, alpha + 0.16)})`);
            }
            ctx.fillStyle = grad;
            ctx.fillRect(0, 0, WIDTH, HEIGHT);
        }

        const primaryText = isDark ? '#FFFFFF' : '#0C0A09';
        const secondaryText = isDark ? 'rgba(255, 255, 255, 0.84)' : '#44403C';
        const mutedText = isDark ? 'rgba(255, 255, 255, 0.62)' : '#78716C';

        let y = 170;
        ctx.fillStyle = isDark ? '#FBBF24' : brandColor;
        ctx.font = `700 28px ${fontFamily}`;
        ctx.fillText((business.category || '').toUpperCase(), WIDTH / 2, y);
        y += 80;

        ctx.save();
        if (isDark) {
            ctx.shadowColor = 'rgba(0,0,0,0.45)';
            ctx.shadowBlur = 16;
        }
        ctx.fillStyle = primaryText;
        ctx.font = `800 68px ${fontFamily}`;
        y = drawWrappedText(ctx, business.name, WIDTH / 2, y, 1000, 78, 2);
        ctx.restore();

        y += 30;

        // Google Pill
        const pillW = 700;
        const pillH = 90;
        const pillX = (WIDTH - pillW) / 2;
        drawRoundedRect(ctx, pillX, y, pillW, pillH, 45);
        ctx.fillStyle = isDark ? 'rgba(255, 255, 255, 0.16)' : 'rgba(255, 255, 255, 0.92)';
        ctx.fill();
        ctx.lineWidth = 3;
        ctx.strokeStyle = isDark ? 'rgba(255, 255, 255, 0.28)' : 'rgba(28, 25, 23, 0.12)';
        ctx.stroke();

        await drawGoogleLogo(ctx, pillX + 42, y + 21, 48);
        ctx.fillStyle = isDark ? '#FFFFFF' : '#1C1917';
        ctx.font = `700 34px ${fontFamily}`;
        ctx.textAlign = 'left';
        ctx.fillText(headline, pillX + 112, y + 57);
        ctx.textAlign = 'center';

        y += pillH + 78;
        drawFiveStars(ctx, WIDTH / 2, y, 38, 22, '#FBBF24');

        y += 74;
        const qrBottom = drawQrBox(y, '#FFFFFF', '#FFFFFF', true);

        ctx.save();
        if (isDark) {
            ctx.shadowColor = 'rgba(0,0,0,0.5)';
            ctx.shadowBlur = 12;
        }
        ctx.fillStyle = primaryText;
        ctx.font = `800 42px ${fontFamily}`;
        ctx.fillText(ctaTitle, WIDTH / 2, qrBottom + 96);

        ctx.fillStyle = secondaryText;
        ctx.font = `500 29px ${fontFamily}`;
        drawWrappedText(ctx, ctaSubtitle, WIDTH / 2, qrBottom + 154, 920, 42, 2);
        ctx.restore();

        if (showUrl) {
            ctx.fillStyle = mutedText;
            ctx.font = `500 24px ${monoFamily}`;
            ctx.fillText(cleanUrl, WIDTH / 2, HEIGHT - 64);
        }
    } else if (template === 'google') {
        // --- TEMPLATE 1: GOOGLE CLASSIC ---
        ctx.fillStyle = '#FFFFFF';
        ctx.fillRect(0, 0, WIDTH, HEIGHT);

        const segW = WIDTH / 4;
        ['#4285F4', '#EA4335', '#FBBC05', '#34A853'].forEach((c, idx) => {
            ctx.fillStyle = c;
            ctx.fillRect(idx * segW, 0, segW + 1, 28);
        });

        ctx.strokeStyle = '#E7E5E4';
        ctx.lineWidth = 6;
        ctx.strokeRect(3, 3, WIDTH - 6, HEIGHT - 6);

        let y = 175;
        ctx.fillStyle = '#78716C';
        ctx.font = `700 28px ${fontFamily}`;
        ctx.fillText((business.category || '').toUpperCase(), WIDTH / 2, y);
        y += 78;

        ctx.fillStyle = '#0C0A09';
        ctx.font = `800 68px ${fontFamily}`;
        y = drawWrappedText(ctx, business.name, WIDTH / 2, y, 1020, 78, 2);
        y += 28;

        const pillW = 700;
        const pillH = 90;
        const pillX = (WIDTH - pillW) / 2;
        drawRoundedRect(ctx, pillX, y, pillW, pillH, 45);
        ctx.fillStyle = '#F5F5F4';
        ctx.fill();
        ctx.lineWidth = 3;
        ctx.strokeStyle = '#E7E5E4';
        ctx.stroke();

        await drawGoogleLogo(ctx, pillX + 42, y + 21, 48);
        ctx.fillStyle = '#1C1917';
        ctx.font = `700 34px ${fontFamily}`;
        ctx.textAlign = 'left';
        ctx.fillText(headline, pillX + 112, y + 57);
        ctx.textAlign = 'center';

        y += pillH + 78;
        drawFiveStars(ctx, WIDTH / 2, y, 38, 22, '#FBBF24');

        y += 74;
        const qrBottom = drawQrBox(y, '#1C1917', '#FFFFFF');

        ctx.fillStyle = '#0C0A09';
        ctx.font = `800 42px ${fontFamily}`;
        ctx.fillText(ctaTitle, WIDTH / 2, qrBottom + 96);

        ctx.fillStyle = '#57534E';
        ctx.font = `500 29px ${fontFamily}`;
        drawWrappedText(ctx, ctaSubtitle, WIDTH / 2, qrBottom + 154, 920, 42, 2);

        if (showUrl) {
            ctx.fillStyle = '#A8A29E';
            ctx.font = `500 24px ${monoFamily}`;
            ctx.fillText(cleanUrl, WIDTH / 2, HEIGHT - 64);
        }
    } else if (template === 'minimal') {
        // --- TEMPLATE 2: MINIMALIS AKRILIK ---
        ctx.fillStyle = '#FAFAF9';
        ctx.fillRect(0, 0, WIDTH, HEIGHT);

        drawRoundedRect(ctx, 48, 48, WIDTH - 96, HEIGHT - 96, 56);
        ctx.fillStyle = '#FFFFFF';
        ctx.fill();
        ctx.lineWidth = 4;
        ctx.strokeStyle = '#E7E5E4';
        ctx.stroke();

        let y = 215;
        ctx.fillStyle = '#1C1917';
        ctx.font = `800 66px ${fontFamily}`;
        y = drawWrappedText(ctx, business.name, WIDTH / 2, y, 960, 76, 2);

        ctx.fillStyle = '#78716C';
        ctx.font = `600 28px ${fontFamily}`;
        ctx.fillText(business.category || '', WIDTH / 2, y + 10);
        y += 74;

        ctx.strokeStyle = '#E7E5E4';
        ctx.lineWidth = 3;
        ctx.beginPath();
        ctx.moveTo(460, y);
        ctx.lineTo(740, y);
        ctx.stroke();

        y += 70;
        drawFiveStars(ctx, WIDTH / 2, y, 36, 20, '#F59E0B');

        y += 72;
        const qrBottom = drawQrBox(y, '#D6D3D1', '#FFFFFF');

        const gRowY = qrBottom + 92;
        await drawGoogleLogo(ctx, WIDTH / 2 - 275, gRowY - 34, 44);
        ctx.fillStyle = '#1C1917';
        ctx.font = `700 36px ${fontFamily}`;
        ctx.textAlign = 'left';
        ctx.fillText(headline, WIDTH / 2 - 216, gRowY);
        ctx.textAlign = 'center';

        ctx.fillStyle = '#57534E';
        ctx.font = `500 28px ${fontFamily}`;
        drawWrappedText(ctx, ctaSubtitle, WIDTH / 2, gRowY + 62, 860, 42, 2);

        if (showUrl) {
            ctx.fillStyle = '#A8A29E';
            ctx.font = `500 24px ${monoFamily}`;
            ctx.fillText(cleanUrl, WIDTH / 2, HEIGHT - 98);
        }
    } else if (template === 'dark') {
        // --- TEMPLATE 3: DARK ELEGAN ---
        ctx.fillStyle = '#111113';
        ctx.fillRect(0, 0, WIDTH, HEIGHT);

        drawRoundedRect(ctx, 36, 36, WIDTH - 72, HEIGHT - 72, 52);
        ctx.lineWidth = 4;
        ctx.strokeStyle = 'rgba(251, 191, 36, 0.38)';
        ctx.stroke();

        let y = 195;
        ctx.fillStyle = '#FBBF24';
        ctx.font = `700 28px ${fontFamily}`;
        ctx.fillText((business.category || '').toUpperCase(), WIDTH / 2, y);
        y += 80;

        ctx.fillStyle = '#FFFFFF';
        ctx.font = `800 68px ${fontFamily}`;
        y = drawWrappedText(ctx, business.name, WIDTH / 2, y, 980, 78, 2);
        y += 34;

        drawFiveStars(ctx, WIDTH / 2, y, 38, 22, '#FBBF24');

        y += 74;
        const qrBottom = drawQrBox(y, '#FBBF24', '#FFFFFF');

        const pillW = 680;
        const pillH = 84;
        const pillX = (WIDTH - pillW) / 2;
        const pillY = qrBottom + 66;
        drawRoundedRect(ctx, pillX, pillY, pillW, pillH, 42);
        ctx.fillStyle = 'rgba(255,255,255,0.08)';
        ctx.fill();
        ctx.lineWidth = 2;
        ctx.strokeStyle = 'rgba(255,255,255,0.18)';
        ctx.stroke();

        await drawGoogleLogo(ctx, pillX + 40, pillY + 20, 44);
        ctx.fillStyle = '#FFFFFF';
        ctx.font = `700 33px ${fontFamily}`;
        ctx.textAlign = 'left';
        ctx.fillText(headline, pillX + 104, pillY + 53);
        ctx.textAlign = 'center';

        ctx.fillStyle = '#E7E5E4';
        ctx.font = `700 34px ${fontFamily}`;
        ctx.fillText(ctaTitle, WIDTH / 2, pillY + 152);

        ctx.fillStyle = '#A8A29E';
        ctx.font = `500 27px ${fontFamily}`;
        drawWrappedText(ctx, ctaSubtitle, WIDTH / 2, pillY + 204, 880, 40, 2);

        if (showUrl) {
            ctx.fillStyle = '#78716C';
            ctx.font = `500 24px ${monoFamily}`;
            ctx.fillText(cleanUrl, WIDTH / 2, HEIGHT - 76);
        }
    } else {
        // --- TEMPLATE 4: BRAND FULL ---
        ctx.fillStyle = '#FFFFFF';
        ctx.fillRect(0, 0, WIDTH, HEIGHT);

        const headerH = 340;
        ctx.fillStyle = brandColor;
        ctx.fillRect(0, 0, WIDTH, headerH);

        ctx.fillStyle = 'rgba(255,255,255,0.85)';
        ctx.font = `700 28px ${fontFamily}`;
        ctx.fillText((business.category || '').toUpperCase(), WIDTH / 2, 130);

        ctx.fillStyle = '#FFFFFF';
        ctx.font = `800 68px ${fontFamily}`;
        drawWrappedText(ctx, business.name, WIDTH / 2, 212, 1020, 78, 2);

        let bodyY = headerH + 74;
        const pillW = 700;
        const pillH = 88;
        const pillX = (WIDTH - pillW) / 2;
        drawRoundedRect(ctx, pillX, bodyY, pillW, pillH, 44);
        ctx.fillStyle = '#F5F5F4';
        ctx.fill();
        ctx.lineWidth = 3;
        ctx.strokeStyle = '#E7E5E4';
        ctx.stroke();

        await drawGoogleLogo(ctx, pillX + 42, bodyY + 20, 48);
        ctx.fillStyle = '#1C1917';
        ctx.font = `700 34px ${fontFamily}`;
        ctx.textAlign = 'left';
        ctx.fillText(headline, pillX + 112, bodyY + 56);
        ctx.textAlign = 'center';

        bodyY += pillH + 72;
        drawFiveStars(ctx, WIDTH / 2, bodyY, 37, 22, '#FBBF24');

        bodyY += 72;
        const qrBottom = drawQrBox(bodyY, qrColorHex || brandColor, '#FFFFFF');

        ctx.fillStyle = '#0C0A09';
        ctx.font = `800 42px ${fontFamily}`;
        ctx.fillText(ctaTitle, WIDTH / 2, qrBottom + 92);

        ctx.fillStyle = '#57534E';
        ctx.font = `500 29px ${fontFamily}`;
        drawWrappedText(ctx, ctaSubtitle, WIDTH / 2, qrBottom + 148, 920, 42, 2);

        if (showUrl) {
            ctx.fillStyle = '#A8A29E';
            ctx.font = `500 24px ${monoFamily}`;
            ctx.fillText(cleanUrl, WIDTH / 2, HEIGHT - 58);
        }
    }

    return canvas.toDataURL('image/png');
}

/**
 * Wrap a single JPEG byte array into a valid, standards-compliant PDF-1.4 Blob
 * with exact physical page dimensions in PDF points (72 pt = 1 inch).
 */
function buildSinglePagePdfBlob(jpegBytes, imgWidthPx, imgHeightPx, pageWidthPt, pageHeightPt) {
    const encoder = new TextEncoder();
    const chunks = [];
    const offsets = [0];
    let byteLength = 0;

    const pushStr = (str) => {
        const bytes = encoder.encode(str);
        chunks.push(bytes);
        byteLength += bytes.length;
    };

    const pushBytes = (bytes) => {
        chunks.push(bytes);
        byteLength += bytes.length;
    };

    const startObj = (id) => {
        offsets[id] = byteLength;
        pushStr(`${id} 0 obj\n`);
    };

    const pw = pageWidthPt.toFixed(2);
    const ph = pageHeightPt.toFixed(2);
    const contentStream = `q\n${pw} 0 0 ${ph} 0 0 cm\n/Im0 Do\nQ\n`;

    pushStr('%PDF-1.4\n%\xFF\xFF\xFF\xFF\n');

    startObj(1);
    pushStr('<< /Type /Catalog /Pages 2 0 R >>\nendobj\n');

    startObj(2);
    pushStr('<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n');

    startObj(3);
    pushStr(
        `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${pw} ${ph}] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>\nendobj\n`,
    );

    startObj(4);
    pushStr(
        `<< /Type /XObject /Subtype /Image /Width ${imgWidthPx} /Height ${imgHeightPx} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${jpegBytes.length} >>\nstream\n`,
    );
    pushBytes(jpegBytes);
    pushStr('\nendstream\nendobj\n');

    startObj(5);
    pushStr(`<< /Length ${contentStream.length} >>\nstream\n${contentStream}endstream\nendobj\n`);

    const xrefOffset = byteLength;
    pushStr('xref\n0 6\n0000000000 65535 f \n');
    for (let i = 1; i <= 5; i++) {
        pushStr(`${String(offsets[i]).padStart(10, '0')} 00000 n \n`);
    }

    pushStr(`trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n${xrefOffset}\n%%EOF`);

    return new Blob(chunks, { type: 'application/pdf' });
}

function dataUrlToUint8Array(dataUrl) {
    const base64 = dataUrl.split(',')[1];
    const binary = atob(base64);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i++) {
        bytes[i] = binary.charCodeAt(i);
    }
    return bytes;
}

/**
 * Render a print-ready PDF Blob for Paket PDF Siap Print.
 * Supported layouts:
 * - 'a5_single': 1x Stand A5 (148 x 210 mm)
 * - 'a4_2up':    2x Stand A6 in 1 A4 Landscape sheet (297 x 210 mm) with cut guide
 * - 'a4_4up':    4x Sticker Cards in 1 A4 Portrait sheet (210 x 297 mm) with cut guides
 */
export async function renderStandCardToPdf(options, layout = 'a4_2up') {
    const cardPngUrl = await renderStandCardToPng(options);
    const cardImg = await loadImage(cardPngUrl);

    const MM_TO_PT = 72 / 25.4;
    const sheetCanvas = document.createElement('canvas');
    const ctx = sheetCanvas.getContext('2d');

    let pageWidthMm;
    let pageHeightMm;

    if (layout === 'a5_single') {
        pageWidthMm = 148;
        pageHeightMm = 210;
        sheetCanvas.width = 1748;
        sheetCanvas.height = 2480;
        ctx.fillStyle = '#FFFFFF';
        ctx.fillRect(0, 0, sheetCanvas.width, sheetCanvas.height);

        const pad = 70;
        const availW = sheetCanvas.width - pad * 2;
        const availH = sheetCanvas.height - pad * 2;
        const scale = Math.min(availW / WIDTH, availH / HEIGHT);
        const drawW = WIDTH * scale;
        const drawH = HEIGHT * scale;
        const x = (sheetCanvas.width - drawW) / 2;
        const y = (sheetCanvas.height - drawH) / 2;

        ctx.drawImage(cardImg, x, y, drawW, drawH);
        ctx.strokeStyle = '#D6D3D1';
        ctx.lineWidth = 3;
        ctx.strokeRect(x, y, drawW, drawH);
    } else if (layout === 'a4_4up') {
        pageWidthMm = 210;
        pageHeightMm = 297;
        sheetCanvas.width = 2480;
        sheetCanvas.height = 3508;
        ctx.fillStyle = '#FFFFFF';
        ctx.fillRect(0, 0, sheetCanvas.width, sheetCanvas.height);

        const margin = 90;
        const gap = 70;
        const cellW = (sheetCanvas.width - margin * 2 - gap) / 2;
        const cellH = (sheetCanvas.height - margin * 2 - gap) / 2;
        const scale = Math.min(cellW / WIDTH, cellH / HEIGHT);
        const drawW = WIDTH * scale;
        const drawH = HEIGHT * scale;

        for (let row = 0; row < 2; row++) {
            for (let col = 0; col < 2; col++) {
                const cx = margin + col * (cellW + gap) + (cellW - drawW) / 2;
                const cy = margin + row * (cellH + gap) + (cellH - drawH) / 2;
                ctx.drawImage(cardImg, cx, cy, drawW, drawH);
                ctx.save();
                ctx.strokeStyle = '#D6D3D1';
                ctx.lineWidth = 3;
                ctx.setLineDash([14, 10]);
                ctx.strokeRect(cx - 2, cy - 2, drawW + 4, drawH + 4);
                ctx.restore();
            }
        }
    } else {
        // Default 'a4_2up': 2x A6 Stand side-by-side on A4 Landscape
        pageWidthMm = 297;
        pageHeightMm = 210;
        sheetCanvas.width = 3508;
        sheetCanvas.height = 2480;
        ctx.fillStyle = '#FFFFFF';
        ctx.fillRect(0, 0, sheetCanvas.width, sheetCanvas.height);

        const margin = 100;
        const gap = 110;
        const cellW = (sheetCanvas.width - margin * 2 - gap) / 2;
        const cellH = sheetCanvas.height - margin * 2;
        const scale = Math.min(cellW / WIDTH, cellH / HEIGHT);
        const drawW = WIDTH * scale;
        const drawH = HEIGHT * scale;

        for (let col = 0; col < 2; col++) {
            const cx = margin + col * (cellW + gap) + (cellW - drawW) / 2;
            const cy = margin + (cellH - drawH) / 2;
            ctx.drawImage(cardImg, cx, cy, drawW, drawH);
            ctx.save();
            ctx.strokeStyle = '#D6D3D1';
            ctx.lineWidth = 3;
            ctx.setLineDash([14, 10]);
            ctx.strokeRect(cx - 2, cy - 2, drawW + 4, drawH + 4);
            ctx.restore();
        }
    }

    const jpegUrl = sheetCanvas.toDataURL('image/jpeg', 0.94);
    const jpegBytes = dataUrlToUint8Array(jpegUrl);

    return buildSinglePagePdfBlob(
        jpegBytes,
        sheetCanvas.width,
        sheetCanvas.height,
        pageWidthMm * MM_TO_PT,
        pageHeightMm * MM_TO_PT,
    );
}
