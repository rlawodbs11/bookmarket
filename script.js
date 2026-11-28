document.addEventListener("DOMContentLoaded", function () {
    console.log("BookMarket 커스텀 스크립트가 연결되었습니다.");
});

// 장바구니 담기 알림 처리 함수
function addToCart(bookName) {
    if (typeof Swal !== "undefined") {
        Swal.fire({
            title: '장바구니 담기',
            text: `'${bookName}' 도서가 장바구니에 담겼습니다.`,
            icon: 'success',
            confirmButtonText: '확인'
        });
    } else {
        alert(`'${bookName}' 도서가 장바구니에 담겼습니다.`);
    }
}