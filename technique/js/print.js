        // Gestion des notifications
        const notification = document.getElementById('notification');
        let timer;

        function hideNotification() {
            if (notification) {
                notification.style.animation = 'fadeOut 0.5s forwards';
                setTimeout(() => notification.remove(), 500);
                clearTimeout(timer);
            }
        }

        if (notification) {
            timer = setTimeout(hideNotification, 5000);
            notification.addEventListener('click', hideNotification);
        }

        // Préparation pour l'impression
        function prepareForPrint() {
            updatePageNumbers();
            window.print();
        }

        // Mise à jour des numéros de page
        function updatePageNumbers() {
            const totalPages = Math.ceil(document.querySelector('.invoice').offsetHeight / (window.innerHeight - 40));
            document.querySelectorAll('.page-total').forEach(el => {
                el.textContent = totalPages;
            });
            
            let pageNum = 1;
            document.querySelectorAll('.page-number').forEach(el => {
                el.textContent = pageNum++;
            });
        }

        // Gestion des sauts de page
        function managePageBreaks() {
            const tables = document.querySelectorAll('table');
            tables.forEach(table => {
                const rows = table.querySelectorAll('tbody tr');
                let currentHeight = 0;
                const maxHeight = window.innerHeight - 150; // Espace disponible par page
                
                rows.forEach((row, index) => {
                    currentHeight += row.offsetHeight;
                    if (currentHeight > maxHeight) {
                        row.classList.add('page-break-before');
                        currentHeight = row.offsetHeight;
                    }
                });
            });
        }

        // // Événements d'impression
        // window.addEventListener('beforeprint', function() {
        //     updatePageNumbers();
        //     managePageBreaks();
        // });

        // window.addEventListener('afterprint', function() {
        //     document.querySelectorAll('.page-break-before').forEach(el => {
        //         el.classList.remove('page-break-before');
        //     });
        // });

        // // Initialisation
        // document.addEventListener('DOMContentLoaded', function() {
        //     updatePageNumbers();
        // });

        // window.addEventListener('resize', updatePageNumbers);
        // =============
     
