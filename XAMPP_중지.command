#!/bin/bash
echo "========================================"
echo "  BookMarket XAMPP (Apache + MariaDB) 중지"
echo "========================================"
echo "Mac 로그인 비밀번호를 입력하면 XAMPP가 중지됩니다."
echo ""

sudo /Applications/XAMPP/xamppfiles/xampp stop
echo ""
sudo /Applications/XAMPP/xamppfiles/xampp status
echo ""
read -n 1 -s -r -p "창을 닫으려면 아무 키나 누르세요..."
echo ""
