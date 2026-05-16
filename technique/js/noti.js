// JavaScript pour gérer l'affichage du dropdown
document.querySelector('.notifications').addEventListener('click', function(e) {
    e.stopPropagation();
    const dropdown = this.querySelector('.dropdown-content');
    dropdown.classList.toggle('scale-0');
    dropdown.classList.toggle('opacity-0');
    dropdown.classList.toggle('scale-100');
    dropdown.classList.toggle('opacity-100');
});

// Fermer le dropdown quand on clique ailleurs
document.addEventListener('click', function() {
    const dropdown = document.querySelector('.dropdown-content');
    dropdown.classList.add('scale-0', 'opacity-0');
    dropdown.classList.remove('scale-100', 'opacity-100');
});