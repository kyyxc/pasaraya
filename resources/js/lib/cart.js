export const CART_STORAGE_KEY = 'pasaraya_cart';

export function getCartStorageKey(userId) {
    if (userId) {
        return `pasaraya_cart_${userId}`;
    }
    return null;
}

export function clearGuestCart() {
    if (typeof window === 'undefined') {
        return;
    }
    try {
        window.localStorage.removeItem(CART_STORAGE_KEY);
    } catch {
        // Ignore storage errors
    }
}

export function getCartItems(userId) {
    if (typeof window === 'undefined' || !userId) {
        return [];
    }

    try {
        const key = getCartStorageKey(userId);
        let raw = window.localStorage.getItem(key);

        // If user-specific key is not set yet, check legacy storage key once
        if (!raw) {
            const legacyRaw = window.localStorage.getItem(CART_STORAGE_KEY);
            if (legacyRaw) {
                window.localStorage.setItem(key, legacyRaw);
                window.localStorage.removeItem(CART_STORAGE_KEY);
                raw = legacyRaw;
            }
        }

        const parsed = raw ? JSON.parse(raw) : [];
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

export function saveCartItems(items, userId) {
    if (typeof window === 'undefined' || !userId) {
        return;
    }

    try {
        const key = getCartStorageKey(userId);
        window.localStorage.setItem(key, JSON.stringify(items));
        // Dispatch storage event manually for same-window updates
        window.dispatchEvent(new Event('cart-updated'));
    } catch {
        // Ignore storage errors
    }
}

export function getCartCount(userId) {
    if (!userId) {
        return 0;
    }
    return getCartItems(userId).reduce((total, item) => total + Number(item.qty || 0), 0);
}

export function getCartGroups(items, deliveryFee, discountThreshold, discountAmount) {
    const groups = new Map();

    items.forEach((item) => {
        const key = item.store_id
            ? `store:${item.store_id}`
            : item.store_slug
                ? `slug:${item.store_slug}`
                : `seller:${item.seller || 'pasaraya'}`;

        if (!groups.has(key)) {
            groups.set(key, {
                key,
                seller: item.seller || 'Pasaraya Seller',
                items: [],
            });
        }

        groups.get(key).items.push(item);
    });

    return [...groups.values()].map((group) => {
        const subtotal = group.items.reduce(
            (total, item) => total + Math.round(Number(item.price) || 0) * Number(item.qty || 0),
            0,
        );
        const shipping = group.items.length > 0 ? deliveryFee : 0;
        const discount = subtotal >= discountThreshold ? discountAmount : 0;

        return {
            ...group,
            subtotal,
            shipping,
            discount,
            total: Math.max(0, subtotal + shipping - discount),
        };
    });
}

export function addProductToCart(product, userId) {
    if (!userId) {
        return [];
    }

    const items = getCartItems(userId);
    const productId = Number(product?.id ?? 0);
    const existingIndex = items.findIndex((item) => Number(item.id) === productId);

    if (existingIndex >= 0) {
        items[existingIndex] = {
            ...items[existingIndex],
            store_id: product?.store_id ?? items[existingIndex].store_id,
            store_slug: product?.store_slug ?? items[existingIndex].store_slug,
            qty: Number(items[existingIndex].qty || 0) + 1,
        };
    } else {
        items.push({
            id: productId,
            store_id: product?.store_id ?? null,
            name: product?.name ?? 'Produk',
            seller: product?.seller ?? product?.store_name ?? 'Pasaraya',
            store_slug: product?.store_slug ?? null,
            price: Number(product?.price ?? 0),
            image: product?.image ?? product?.images?.[0]?.image ?? '/images/producs/image_1.webp',
            qty: 1,
        });
    }

    saveCartItems(items, userId);
    return items;
}

export function updateCartItemQuantity(productId, nextQty, userId) {
    if (!userId) {
        return [];
    }

    const items = getCartItems(userId)
        .map((item) => (Number(item.id) === Number(productId) ? { ...item, qty: Math.max(1, Number(nextQty) || 1) } : item))
        .filter((item) => Number(item.qty) > 0);

    saveCartItems(items, userId);
    return items;
}

export function removeCartItem(productId, userId) {
    if (!userId) {
        return [];
    }

    const items = getCartItems(userId).filter((item) => Number(item.id) !== Number(productId));
    saveCartItems(items, userId);
    return items;
}
