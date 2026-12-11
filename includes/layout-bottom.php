<?php
/* =====================================================
   SHARED PAGE BOTTOM: share dialog, media viewer, scripts
===================================================== */
?>
    <div class="overlay" data-share hidden role="dialog" aria-modal="true" aria-labelledby="share-title">
        <div class="share-box">
            <h2 id="share-title">Share this page</h2>
            <ul class="share-list">
                <li><a href="#" data-share-to="facebook" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-facebook-f" aria-hidden="true"></i>Facebook</a></li>
                <li><a href="#" data-share-to="x" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-x-twitter" aria-hidden="true"></i>X</a></li>
                <li><a href="#" data-share-to="linkedin" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-linkedin-in" aria-hidden="true"></i>LinkedIn</a></li>
                <li><a href="#" data-share-to="whatsapp" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i>WhatsApp</a></li>
                <li><button type="button" data-copy-link><i class="fa-solid fa-link" aria-hidden="true"></i><span>Copy link</span></button></li>
                <li><button type="button" data-share-close data-autofocus><i class="fa-solid fa-xmark" aria-hidden="true"></i><span>Close</span></button></li>
            </ul>
        </div>
    </div>

    <div class="overlay" data-lightbox-layer hidden role="dialog" aria-modal="true" aria-label="Media viewer">
        <button class="close-btn" type="button" data-lightbox-close data-autofocus aria-label="Close viewer">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
        <div class="lightbox__stage" data-lightbox-stage></div>
    </div>

    <script src="js/site.js"></script>
</body>
</html>
