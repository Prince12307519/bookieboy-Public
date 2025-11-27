// Firebase configuration
const firebaseConfig = {
    apiKey: "AIzaSyBcxjfsD3ZJ2q9CfVsFVthYgcif7pJYHA8",
    authDomain: "booksfinder-e.firebaseapp.com",
    projectId: "booksfinder-e",
    storageBucket: "booksfinder-e.appspot.com",
    messagingSenderId: "381537039664",
    appId: "1:381537039664:web:2d630c59f7be7f13d644f5"
};

// Initialize Firebase
firebase.initializeApp(firebaseConfig);
const auth = firebase.auth();
const db = firebase.firestore();

// User favorites management
class FavoritesManager {
    constructor() {
        this.currentUser = null;
        this.favorites = new Set();
        this.db = db;
    }

    async initialize(userId) {
        if (!userId) return;
        this.currentUser = userId;
        await this.loadFavorites();
    }

    async loadFavorites() {
        if (!this.currentUser) return;
        try {
            const doc = await this.db.collection('userFavorites').doc(this.currentUser).get();
            if (doc.exists) {
                const data = doc.data();
                this.favorites = new Set(data.books || []);
                this.updateFavoriteButtons();
            }
        } catch (error) {
            console.error('Error loading favorites:', error);
        }
    }

    async toggleFavorite(book) {
        if (!this.currentUser) return;
        const bookId = book.id || book.key;
        if (!bookId) {
            console.error('Book has no ID:', book);
            return;
        }
        if (this.favorites.has(bookId)) {
            this.favorites.delete(bookId);
        } else {
            this.favorites.add(bookId);
        }
        try {
            await this.db.collection('userFavorites').doc(this.currentUser).set({
                books: Array.from(this.favorites)
            });
            this.updateFavoriteButtons();
        } catch (error) {
            console.error('Error updating favorites:', error);
        }
    }

    updateFavoriteButtons() {
        document.querySelectorAll('.favorite-btn').forEach(btn => {
            const bookId = btn.dataset.bookId;
            const icon = btn.querySelector('i');
            if (!icon) return;
            if (this.favorites.has(bookId)) {
                icon.classList.remove('ri-heart-line');
                icon.classList.add('ri-heart-fill');
                btn.classList.add('favorite-active');
                // Heart animation
                icon.classList.add('heart-animate');
                setTimeout(() => icon.classList.remove('heart-animate'), 300);
            } else {
                icon.classList.remove('ri-heart-fill');
                icon.classList.add('ri-heart-line');
                btn.classList.remove('favorite-active');
            }
        });
    }

    updateButton(bookId) {
        document.querySelectorAll(`.favorite-btn[data-book-id="${bookId}"]`).forEach(btn => {
            const icon = btn.querySelector('i');
            if (!icon) return;
            if (this.favorites.has(bookId)) {
                icon.classList.remove('ri-heart-line');
                icon.classList.add('ri-heart-fill');
                btn.classList.add('favorite-active');
                // Heart animation
                icon.classList.add('heart-animate');
                setTimeout(() => icon.classList.remove('heart-animate'), 300);
            } else {
                icon.classList.remove('ri-heart-fill');
                icon.classList.add('ri-heart-line');
                btn.classList.remove('favorite-active');
            }
        });
    }

    isFavorite(bookId) {
        return this.favorites.has(bookId);
    }
}

// Initialize favorites manager
// const favoritesManager = new FavoritesManager();
