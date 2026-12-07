#!/bin/bash
echo "========================================"
echo "  BookMarket XAMPP (Apache + MariaDB) 시작"
echo "========================================"
echo "Mac 로그인 비밀번호를 입력하면 XAMPP가 시작됩니다."
echo ""

sudo /Applications/XAMPP/xamppfiles/xampp start
echo ""
sudo /Applications/XAMPP/xamppfiles/xampp status
echo ""
echo "BookMarket 페이지를 엽니다: http://localhost/bookmarket/welcome.php"
open "http://localhost/bookmarket/welcome.php"
echo ""
read -n 1 -s -r -p "창을 닫으려면 아무 키나 누르세요..."
echo ""
