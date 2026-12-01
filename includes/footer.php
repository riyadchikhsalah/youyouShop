    <footer class="site-footer">
        <div class="container footer-grid">
            <div>
                <h4>من نحن</h4>
                <p>متجر رجالي فاخر يجمع بين الأناقة والراحة في كل قطعة.</p>
            </div>
            <div>
                <h4>تواصل معنا</h4>
                <ul>
                    <li>الهاتف: 055 000 0000</li>
                    <li>العنوان: الجزائر</li>
                    <li>الدفع عند الاستلام</li>
                </ul>
            </div>
            <div>
                <h4>روابط سريعة</h4>
                <ul>
                    <li><a href="<?= e(urlFor()) ?>">الرئيسية</a></li>
                    <li><a href="<?= e(urlFor('checkout.php')) ?>">طلبياتك</a></li>
                    <li><a href="<?= e(urlFor('admin/login.php')) ?>">لوحة التحكم</a></li>
                </ul>
            </div>
        </div>
        <div class="copyright">© <?= date('Y') ?> Youyou Shop. جميع الحقوق محفوظة.</div>
    </footer>
    <script src="<?= e(assetUrl('js/site.js')) ?>"></script>
</body>
</html>
