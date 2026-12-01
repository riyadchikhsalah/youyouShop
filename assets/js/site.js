window.YouyouOrderList = {
    key: 'youyouShopOrderList',
    read() {
        const stored = localStorage.getItem(this.key);
        if (stored === null) {
            return [];
        }
        const items = JSON.parse(stored);
        if (!Array.isArray(items)) {
            throw new Error('قائمة الطلبيات غير صالحة.');
        }
        return items;
    },
    save(items) {
        if (!Array.isArray(items)) {
            throw new Error('قائمة الطلبيات غير صالحة.');
        }
        localStorage.setItem(this.key, JSON.stringify(items));
        window.dispatchEvent(new Event('youyou-cart-updated'));
    },
};

function doSomething() {
    console.log("Hello World");
}

function updateOrderCount() {
    document.querySelectorAll('[data-cart-count]').forEach((counter) => {
        try {
            const count = window.YouyouOrderList.read().reduce(
                (total, item) => total + Math.max(0, Number(item.quantity) || 0),
                0
            );
            counter.textContent = String(count);
            counter.hidden = count === 0;
        } catch (error) {
            counter.textContent = '!';
            counter.hidden = false;
        }
    });
}

document.addEventListener('DOMContentLoaded', function () {
    const qty = document.querySelector('input[name="quantity"]');
    if (qty) {
        qty.addEventListener('input', function () {
            if (Number(this.value) < 1) {
                this.value = 1;
            }
        });
    }

    updateOrderCount();
});

window.addEventListener('youyou-cart-updated', updateOrderCount);
