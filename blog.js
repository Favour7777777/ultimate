(function(){
    const navbar = document.querySelector(".navbar");
    const menuButton = document.querySelector(".menu-btn");
    const mobileMenu = document.querySelector(".mobile-menu");
    const revealItems = document.querySelectorAll(".journal-reveal");

    window.addEventListener("scroll", function(){
        if(navbar){
            navbar.classList.toggle("sticky", window.scrollY > 50);
        }
    }, {passive:true});

    if(menuButton && mobileMenu){
        menuButton.setAttribute("role", "button");
        menuButton.setAttribute("tabindex", "0");
        menuButton.setAttribute("aria-label", "Toggle navigation menu");
        menuButton.setAttribute("aria-expanded", "false");

        function toggleMenu(){
            const isOpen = mobileMenu.classList.toggle("active");
            menuButton.setAttribute("aria-expanded", String(isOpen));
        }

        menuButton.addEventListener("click", toggleMenu);
        menuButton.addEventListener("keydown", function(event){
            if(event.key === "Enter" || event.key === " "){
                event.preventDefault();
                toggleMenu();
            }
        });
        mobileMenu.querySelectorAll("a").forEach(function(link){
            link.addEventListener("click", function(){
                mobileMenu.classList.remove("active");
                menuButton.setAttribute("aria-expanded", "false");
            });
        });
        document.addEventListener("keydown", function(event){
            if(event.key === "Escape"){
                mobileMenu.classList.remove("active");
                menuButton.setAttribute("aria-expanded", "false");
            }
        });
    }

    if(!("IntersectionObserver" in window) || window.matchMedia("(prefers-reduced-motion: reduce)").matches){
        revealItems.forEach(function(item){item.classList.add("is-visible");});
        return;
    }

    const observer = new IntersectionObserver(function(entries){
        entries.forEach(function(entry){
            if(entry.isIntersecting){
                entry.target.classList.add("is-visible");
                observer.unobserve(entry.target);
            }
        });
    }, {threshold:.12});
    revealItems.forEach(function(item){observer.observe(item);});
}());
