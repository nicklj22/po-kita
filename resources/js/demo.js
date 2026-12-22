// The example PO on the home page. Everything stays in this tab: nothing is sent or saved.
const LETTERS = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

document.addEventListener('alpine:init', () => {
    window.Alpine.store('demo', {
        products: [],
        cart: [],
        sold: [],
        orders: [],
        open: true,
        percent: 50,

        load(products) {
            this.products = products;
            this.cart = products.map(() => 0);
            this.sold = products.map(() => 0);
        },

        left(i) {
            return this.products[i].quota - this.sold[i];
        },

        canAdd(i) {
            return this.open && this.cart[i] < this.left(i);
        },

        add(i) {
            if (this.canAdd(i)) {
                this.cart[i]++;
            }
        },

        remove(i) {
            this.cart[i] = Math.max(0, this.cart[i] - 1);
        },

        get total() {
            return this.products.reduce((sum, product, i) => sum + product.price * this.cart[i], 0);
        },

        // 0% means no down payment, so the buyer pays everything at once, as in the app.
        get now() {
            return Number(this.percent) === 0 ? this.total : Math.ceil((this.total * this.percent) / 100);
        },

        get received() {
            return this.orders.reduce((sum, order) => sum + order.now, 0);
        },

        get unpaid() {
            return this.orders.reduce((sum, order) => sum + order.total - order.now, 0);
        },

        place() {
            if (!this.open || this.total === 0) {
                return;
            }

            const code = Array.from({ length: 6 }, () => LETTERS[Math.floor(Math.random() * LETTERS.length)]).join('');

            this.orders.unshift({ code, total: this.total, now: this.now });
            this.sold = this.sold.map((count, i) => count + this.cart[i]);
            this.cart = this.cart.map(() => 0);
        },

        toggleOpen(open) {
            this.open = open;

            if (!open) {
                this.cart = this.cart.map(() => 0);
            }
        },

        buyOut(i) {
            this.toggleOpen(true);
            this.cart = this.cart.map((count, j) => (j === i ? this.left(i) : 0));
            this.place();
        },

        reset() {
            this.load(this.products);
            this.orders = [];
            this.open = true;
            this.percent = 50;
        },

        rupiah(amount) {
            return 'Rp ' + String(amount).replace(/\B(?=(\d{3})+$)/g, '.');
        },

        show(id) {
            const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const target = document.getElementById(id);

            target.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'start' });
            target.focus({ preventScroll: true });
        },
    });
});
