from flask import Flask, request, jsonify
from sentence_transformers import SentenceTransformer

app = Flask(__name__)
# Load the 384-dimensional dense vector model
model = SentenceTransformer("all-MiniLM-L6-v2")

@app.route("/embed", methods=["POST"])
def embed():
    data = request.json
    texts = data.get("texts", [])
    if not texts:
        return jsonify({"error": "No texts provided"}), 400
    
    # Generate semantic values
    embeddings = model.encode(texts)
    
    # Convert numpy arrays to lists for JSON serialization
    embeddings_list = [emb.tolist() for emb in embeddings]
    return jsonify({"embeddings": embeddings_list})

if __name__ == "__main__":
    app.run(host="0.0.0.0", port=5000)
