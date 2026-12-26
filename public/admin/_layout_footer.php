                <footer class="admin-footer">VOGUE KRABI · ADMIN CONSOLE</footer>
            </main>
        </div>
    </div>
    <script src="../js/admin-actions.js" defer></script>
    <?php if ($adminPage === 'catalog'): ?>
        <script src="../js/admin-catalog.js" defer></script>
    <?php endif; ?>
    <?php if ($adminPage === 'accounts'): ?>
        <script src="../js/password-toggle.js" defer></script>
    <?php endif; ?>
</body>
</html>
