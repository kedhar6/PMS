// CPMS small UI helpers
(function(){
    // Highlight active nav link based on current path
    try{
        const links = document.querySelectorAll('.navbar-nav .nav-link');
        const path = window.location.pathname || window.location.href;
        links.forEach(a=>{
            try{
                const href = a.getAttribute('href');
                if(!href) return;
                // Compare only pathname portion to avoid base_url mismatch
                if(path.endsWith(href) || path.indexOf(href) !== -1){
                    a.classList.add('active');
                }
            }catch(e){}
        });
    }catch(e){}

    // Confirm action helper: elements with data-confirm attribute will show JS confirm()
    document.addEventListener('click', function(e){
        const el = e.target.closest('[data-confirm]');
        if(!el) return;
        const msg = el.getAttribute('data-confirm') || 'Are you sure?';
        if(!confirm(msg)){
            e.preventDefault();
            e.stopPropagation();
        }
    });
})();
