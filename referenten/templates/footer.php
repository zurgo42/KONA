        </main>

        <?php if (REF_FOOTER_HTML !== ''): ?>
        <footer class="page-footer">
            <?= REF_FOOTER_HTML ?>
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
