        </main>

        <?php if (REF_FOOTER_COPYRIGHT !== '' || REF_FOOTER_IMPRESSUM_URL !== '' || REF_FOOTER_DATENSCHUTZ_URL !== ''): ?>
        <footer class="page-footer">
            <?= REF_FOOTER_COPYRIGHT ?>
            <?php if (REF_FOOTER_IMPRESSUM_URL !== ''): ?>
                <?= REF_FOOTER_COPYRIGHT !== '' ? '|' : '' ?> <a href="<?= Security::escape(REF_FOOTER_IMPRESSUM_URL) ?>" target="_blank" rel="noopener">Impressum</a>
            <?php endif; ?>
            <?php if (REF_FOOTER_DATENSCHUTZ_URL !== ''): ?>
                | <a href="<?= Security::escape(REF_FOOTER_DATENSCHUTZ_URL) ?>" target="_blank" rel="noopener">Datenschutz</a>
            <?php endif; ?>
        </footer>
        <?php endif; ?>
    </div>

    <!-- Modal für Vortragsdetails -->
    <div id="detailModal" class="modal">
        <div class="modal-content">
            <span class="modal-close">&times;</span>
            <div id="modalBody"></div>
        </div>
    </div>

    <script src="js/referenten.js"></script>
</body>
</html>
